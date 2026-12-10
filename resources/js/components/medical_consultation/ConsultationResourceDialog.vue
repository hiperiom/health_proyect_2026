<script setup lang="ts">
import {
    Camera,
    CheckCircle2,
    FileText,
    FolderOpen,
    Image as ImageIcon,
    Plus,
    PlusCircle,
    Trash2,
} from '@lucide/vue';
import type { Component } from 'vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type {
    ConsultationResourceKey,
    ConsultationResourceMeta,
    ConsultationResourceRecord,
} from '@/types/medical_consultation';

const props = defineProps<{
    open: boolean;
    resource: ConsultationResourceMeta | null;
    records: ConsultationResourceRecord[];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    add: [payload: { key: ConsultationResourceKey; title: string; notes: string }];
    remove: [payload: { key: ConsultationResourceKey; id: string }];
}>();

const RESOURCE_ICONS: Record<ConsultationResourceKey, Component> = {
    recipes: FileText,
    estudios: PlusCircle,
    fotos: Camera,
    imagenes: ImageIcon,
    archivos: FolderOpen,
    constancias: CheckCircle2,
};

const titleInput = ref('');
const notesInput = ref('');

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            titleInput.value = '';
            notesInput.value = '';
        }
    },
);

function submitRecord(): void {
    if (!props.resource || !titleInput.value.trim()) {
        return;
    }

    emit('add', {
        key: props.resource.key,
        title: titleInput.value.trim(),
        notes: notesInput.value.trim(),
    });

    titleInput.value = '';
    notesInput.value = '';
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[540px]">
            <DialogHeader class="border-b border-border pb-4">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/12 text-primary"
                    >
                        <component
                            :is="
                                resource
                                    ? RESOURCE_ICONS[resource.key]
                                    : FileText
                            "
                            class="h-5 w-5"
                        />
                    </div>
                    <div>
                        <DialogTitle class="text-base font-bold text-foreground">
                            {{ resource?.title ?? 'Recurso Clínico' }}
                        </DialogTitle>
                        <DialogDescription class="text-xs text-muted-foreground">
                            Gestión rápida vinculada a la consulta actual
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <div v-if="resource" class="space-y-4 py-1">
                <div
                    class="rounded-xl border border-border bg-muted/40 p-4"
                >
                    <div
                        class="mb-1 text-xs font-bold tracking-wider text-muted-foreground uppercase"
                    >
                        Resumen
                    </div>
                    <p class="text-xs leading-relaxed text-foreground">
                        {{ resource.summary }}
                    </p>
                    <div
                        class="mt-3 inline-flex items-center gap-1.5 rounded-md bg-primary/12 px-2.5 py-1 text-xs font-semibold text-primary"
                    >
                        {{ records.length }}
                        {{
                            records.length === 1
                                ? 'registro disponible'
                                : 'registros disponibles'
                        }}
                    </div>
                </div>

                <!-- Formulario rápido para agregar registro -->
                <form
                    class="flex flex-col gap-2 rounded-xl border border-border bg-card p-3 sm:flex-row"
                    @submit.prevent="submitRecord"
                >
                    <Input
                        v-model="titleInput"
                        type="text"
                        :placeholder="`Nuevo registro en ${resource.label.toLowerCase()}...`"
                        class="h-9 flex-1 text-xs"
                    />
                    <Input
                        v-model="notesInput"
                        type="text"
                        placeholder="Detalle opcional"
                        class="h-9 flex-1 text-xs"
                    />
                    <Button
                        type="submit"
                        size="sm"
                        class="h-9 shrink-0 gap-1"
                        :disabled="!titleInput.trim()"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        Agregar
                    </Button>
                </form>

                <!-- Lista de registros o estado vacío -->
                <div
                    v-if="records.length === 0"
                    class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border py-8 text-center text-muted-foreground"
                >
                    <FileText class="mb-2 h-9 w-9 opacity-25" />
                    <p class="text-xs font-medium text-foreground">
                        No hay {{ resource.title.toLowerCase() }} registrados
                        para este paciente
                    </p>
                    <p class="mt-1 text-[11px] text-muted-foreground">
                        Puede agregar nuevos registros directamente desde aquí
                    </p>
                </div>

                <div
                    v-else
                    class="max-h-[220px] space-y-2 overflow-y-auto pr-1"
                >
                    <div
                        v-for="record in records"
                        :key="record.id"
                        class="flex items-start justify-between gap-2 rounded-xl border border-border bg-background/70 px-3.5 py-2.5"
                    >
                        <div class="min-w-0">
                            <div class="truncate text-xs font-semibold text-foreground">
                                {{ record.title }}
                            </div>
                            <div
                                v-if="record.notes"
                                class="mt-0.5 text-[11px] text-muted-foreground"
                            >
                                {{ record.notes }}
                            </div>
                            <div class="mt-1 text-[10px] text-muted-foreground">
                                Registrado a las {{ record.createdAt }}
                            </div>
                        </div>
                        <button
                            type="button"
                            class="rounded-md p-1 text-muted-foreground transition-colors hover:bg-destructive/10 hover:text-destructive"
                            title="Eliminar registro"
                            @click="
                                emit('remove', {
                                    key: resource.key,
                                    id: record.id,
                                })
                            "
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
