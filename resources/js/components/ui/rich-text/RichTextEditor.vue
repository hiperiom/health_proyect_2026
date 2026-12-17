<script setup lang="ts">
import {
    Bold,
    Heading3,
    Heading4,
    Italic,
    List,
    ListOrdered,
    Minus,
    Quote,
    Redo2,
    RemoveFormatting,
    Underline,
    Undo2,
} from '@lucide/vue';
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';
import { Editor, EditorContent } from '@tiptap/vue-3';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { isRichTextEmpty, sanitizeClientRichText } from '@/lib/richText';

const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        id?: string;
        name?: string;
        placeholder?: string;
        disabled?: boolean;
        readonly?: boolean;
        required?: boolean;
        compact?: boolean;
        minHeight?: string;
        invalid?: boolean;
        ariaLabel?: string;
    }>(),
    {
        modelValue: '',
        id: undefined,
        name: undefined,
        placeholder: '',
        disabled: false,
        readonly: false,
        required: false,
        compact: false,
        minHeight: undefined,
        invalid: false,
        ariaLabel: undefined,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    input: [value: string];
    blur: [];
}>();

const editor = shallowRef<Editor | null>(null);
const isFocused = ref(false);
let syncingFromModel = false;

const isEditable = computed(() => !props.disabled && !props.readonly);

const resolvedMinHeight = computed(() => {
    if (props.minHeight) {
        return props.minHeight;
    }

    return props.compact ? '74px' : '116px';
});

function normalizeExternalContent(raw: string | null | undefined): string {
    return sanitizeClientRichText(raw);
}

function buildEditorAttributes(): Record<string, string> {
    return {
        class: 'clinic-richtext-prosemirror',
        role: 'textbox',
        'aria-multiline': 'true',
        'aria-label':
            props.ariaLabel || props.placeholder || 'Editor de texto enriquecido',
        'aria-disabled': props.disabled ? 'true' : 'false',
        'aria-readonly': props.readonly ? 'true' : 'false',
        'aria-required': props.required ? 'true' : 'false',
        'aria-invalid': props.invalid ? 'true' : 'false',
    };
}

function focusEditor(): void {
    if (!isEditable.value) {
        return;
    }

    editor.value?.commands.focus();
}

onMounted(() => {
    editor.value = new Editor({
        content: normalizeExternalContent(props.modelValue),
        editable: isEditable.value,
        extensions: [
            StarterKit.configure({
                heading: {
                    levels: [3, 4],
                },
                code: false,
                codeBlock: false,
                strike: false,
                link: false,
            }),
            Placeholder.configure({
                placeholder: props.placeholder,
            }),
        ],
        editorProps: {
            attributes: buildEditorAttributes(),
        },
        onFocus: () => {
            isFocused.value = true;
        },
        onBlur: () => {
            isFocused.value = false;
            emit('blur');
        },
        onUpdate: ({ editor: instance }) => {
            if (syncingFromModel) {
                return;
            }

            const html = instance.getHTML();
            const normalized = isRichTextEmpty(html) ? '' : html;

            emit('update:modelValue', normalized);
            emit('input', normalized);
        },
    });
});

watch(
    () => props.modelValue,
    (nextValue) => {
        const instance = editor.value;

        if (!instance) {
            return;
        }

        const targetHtml = normalizeExternalContent(nextValue);
        const currentHtml = isRichTextEmpty(instance.getHTML())
            ? ''
            : instance.getHTML();

        if (targetHtml === currentHtml) {
            return;
        }

        syncingFromModel = true;
        instance.commands.setContent(targetHtml, { emitUpdate: false });
        syncingFromModel = false;
    },
);

watch(isEditable, (editable) => {
    const instance = editor.value;

    if (!instance) {
        return;
    }

    instance.setEditable(editable);
    instance.setOptions({
        editorProps: {
            attributes: buildEditorAttributes(),
        },
    });
});

watch(
    () => [props.invalid, props.required, props.placeholder] as const,
    () => {
        const instance = editor.value;

        if (!instance) {
            return;
        }

        instance.setOptions({
            editorProps: {
                attributes: buildEditorAttributes(),
            },
        });
    },
);

onBeforeUnmount(() => {
    editor.value?.destroy();
    editor.value = null;
});

function clearFormatting(): void {
    const instance = editor.value;

    if (!instance || !isEditable.value) {
        return;
    }

    instance.chain().focus().unsetAllMarks().clearNodes().run();
}
</script>

<template>
    <div
        class="clinic-richtext-editor"
        :class="{
            'is-compact': compact,
            'is-focused': isFocused,
            'is-disabled': disabled,
            'is-readonly': readonly && !disabled,
            'is-invalid': invalid,
        }"
        :style="{ '--clinic-richtext-min-h': resolvedMinHeight }"
    >
        <!-- Proxy focusable sin name para vincular clicks de <Label :for="id"> al editor -->
        <input
            v-if="id"
            :id="id"
            type="text"
            readonly
            tabindex="-1"
            aria-hidden="true"
            class="clinic-richtext-focus-proxy"
            @focus="focusEditor"
        />

        <!-- Hidden input para compatibilidad directa con formularios <Form name="..."> -->
        <input
            v-if="name"
            type="hidden"
            :name="name"
            :value="modelValue ?? ''"
        />

        <div
            v-if="editor && !readonly"
            class="clinic-richtext-toolbar"
            role="toolbar"
            aria-label="Formato de texto enriquecido"
        >
            <div class="clinic-richtext-group">
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('bold') }"
                    :disabled="disabled"
                    title="Negrita"
                    aria-label="Negrita"
                    :aria-pressed="editor.isActive('bold')"
                    @click="editor.chain().focus().toggleBold().run()"
                >
                    <Bold class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('italic') }"
                    :disabled="disabled"
                    title="Cursiva"
                    aria-label="Cursiva"
                    :aria-pressed="editor.isActive('italic')"
                    @click="editor.chain().focus().toggleItalic().run()"
                >
                    <Italic class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('underline') }"
                    :disabled="disabled"
                    title="Subrayado"
                    aria-label="Subrayado"
                    :aria-pressed="editor.isActive('underline')"
                    @click="editor.chain().focus().toggleUnderline().run()"
                >
                    <Underline class="clinic-richtext-icon" />
                </button>
            </div>

            <span class="clinic-richtext-divider" aria-hidden="true" />

            <div class="clinic-richtext-group">
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{
                        'is-active': editor.isActive('heading', { level: 3 }),
                    }"
                    :disabled="disabled"
                    title="Subtítulo"
                    aria-label="Subtítulo"
                    :aria-pressed="editor.isActive('heading', { level: 3 })"
                    @click="
                        editor.chain().focus().toggleHeading({ level: 3 }).run()
                    "
                >
                    <Heading3 class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{
                        'is-active': editor.isActive('heading', { level: 4 }),
                    }"
                    :disabled="disabled"
                    title="Encabezado menor"
                    aria-label="Encabezado menor"
                    :aria-pressed="editor.isActive('heading', { level: 4 })"
                    @click="
                        editor.chain().focus().toggleHeading({ level: 4 }).run()
                    "
                >
                    <Heading4 class="clinic-richtext-icon" />
                </button>
            </div>

            <span class="clinic-richtext-divider" aria-hidden="true" />

            <div class="clinic-richtext-group">
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('bulletList') }"
                    :disabled="disabled"
                    title="Lista con viñetas"
                    aria-label="Lista con viñetas"
                    :aria-pressed="editor.isActive('bulletList')"
                    @click="editor.chain().focus().toggleBulletList().run()"
                >
                    <List class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('orderedList') }"
                    :disabled="disabled"
                    title="Lista numerada"
                    aria-label="Lista numerada"
                    :aria-pressed="editor.isActive('orderedList')"
                    @click="editor.chain().focus().toggleOrderedList().run()"
                >
                    <ListOrdered class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :class="{ 'is-active': editor.isActive('blockquote') }"
                    :disabled="disabled"
                    title="Cita o resaltado"
                    aria-label="Cita o resaltado"
                    :aria-pressed="editor.isActive('blockquote')"
                    @click="editor.chain().focus().toggleBlockquote().run()"
                >
                    <Quote class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :disabled="disabled"
                    title="Línea divisoria"
                    aria-label="Línea divisoria"
                    @click="editor.chain().focus().setHorizontalRule().run()"
                >
                    <Minus class="clinic-richtext-icon" />
                </button>
            </div>

            <span class="clinic-richtext-divider" aria-hidden="true" />

            <div class="clinic-richtext-group">
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :disabled="disabled || !editor.can().undo()"
                    title="Deshacer"
                    aria-label="Deshacer"
                    @click="editor.chain().focus().undo().run()"
                >
                    <Undo2 class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :disabled="disabled || !editor.can().redo()"
                    title="Rehacer"
                    aria-label="Rehacer"
                    @click="editor.chain().focus().redo().run()"
                >
                    <Redo2 class="clinic-richtext-icon" />
                </button>
                <button
                    type="button"
                    class="clinic-richtext-btn"
                    :disabled="disabled"
                    title="Limpiar formato"
                    aria-label="Limpiar formato"
                    @click="clearFormatting"
                >
                    <RemoveFormatting class="clinic-richtext-icon" />
                </button>
            </div>
        </div>

        <div class="clinic-richtext-surface" @click="focusEditor">
            <EditorContent v-if="editor" :editor="editor" />
        </div>
    </div>
</template>
