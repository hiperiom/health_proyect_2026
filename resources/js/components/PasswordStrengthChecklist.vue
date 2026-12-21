<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { evaluatePasswordStrength } from '@/lib/passwordStrength';

const props = withDefaults(
    defineProps<{
        password: string;
        confirmation?: string;
        id?: string;
    }>(),
    {
        confirmation: '',
        id: undefined,
    },
);

const evaluation = computed(() =>
    evaluatePasswordStrength(props.password, props.confirmation),
);

const strengthValueText = computed(() => {
    const { score, maxScore, level } = evaluation.value;

    if (level === 'empty') {
        return 'Sin contraseña';
    }

    const levelLabel =
        level === 'weak' ? 'Débil' : level === 'medium' ? 'Media' : 'Fuerte';

    return `${levelLabel} (${score} de ${maxScore} requisitos cumplidos)`;
});
</script>

<template>
    <div :id="props.id" class="password-strength">
        <div
            class="password-strength-track"
            role="progressbar"
            aria-label="Fortaleza de la contraseña"
            :aria-valuenow="evaluation.score"
            aria-valuemin="0"
            :aria-valuemax="evaluation.maxScore"
            :aria-valuetext="strengthValueText"
        >
            <span
                class="password-strength-fill"
                :data-level="evaluation.level"
                :style="{ '--strength-ratio': String(evaluation.ratio) }"
            />
        </div>

        <ul
            class="password-strength-list"
            aria-label="Requisitos de la contraseña"
        >
            <li
                v-for="requirement in evaluation.requirements"
                :key="requirement.key"
                class="password-strength-item"
                :data-met="requirement.met ? 'true' : 'false'"
            >
                <span class="password-strength-dot" aria-hidden="true">
                    <Check
                        v-if="requirement.met"
                        class="password-strength-check"
                        :stroke-width="3"
                    />
                </span>
                <span class="password-strength-text">
                    {{ requirement.label }}
                </span>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.password-strength {
    --strength-ease-spring: cubic-bezier(0.22, 1, 0.36, 1);
    --strength-ease-smooth: cubic-bezier(0.4, 0, 0.2, 1);
    display: grid;
    gap: 0.875rem;
    min-width: 0;
}

.password-strength-track {
    position: relative;
    width: 100%;
    height: 0.25rem;
    overflow: hidden;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
}

.password-strength-fill {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: inherit;
    transform-origin: left center;
    transform: scaleX(var(--strength-ratio, 0));
    background-color: transparent;
    transition:
        transform 260ms var(--strength-ease-spring),
        background-color 200ms var(--strength-ease-smooth);
}

.password-strength-fill[data-level='weak'] {
    background-color: var(--bs-danger);
}

.password-strength-fill[data-level='medium'] {
    background-color: var(--bs-warning);
}

.password-strength-fill[data-level='strong'] {
    background-color: var(--bs-success);
}

.password-strength-list {
    margin: 0;
    padding: 0;
    list-style: none;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 0.625rem 1rem;
}

@media (min-width: 400px) {
    .password-strength-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.password-strength-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-width: 0;
}

.password-strength-dot {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.125rem;
    height: 1.125rem;
    flex-shrink: 0;
    border-radius: 9999px;
    background-color: var(--bs-secondary-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-white);
    transition:
        background-color 180ms var(--strength-ease-smooth),
        border-color 180ms var(--strength-ease-smooth),
        transform 200ms var(--strength-ease-spring);
}

.password-strength-item[data-met='true'] .password-strength-dot {
    background-color: var(--bs-success);
    border-color: var(--bs-success);
    transform: scale(1.04);
}

.password-strength-check {
    width: 0.6875rem;
    height: 0.6875rem;
}

.password-strength-text {
    font-size: var(--clinic-text-xs);
    line-height: 1.3;
    color: var(--bs-secondary-color);
    transition: color 180ms var(--strength-ease-smooth);
}

.password-strength-item[data-met='true'] .password-strength-text {
    color: var(--bs-body-color);
}

@media (prefers-reduced-motion: reduce) {
    .password-strength-fill,
    .password-strength-dot,
    .password-strength-text {
        transition: none;
    }
}
</style>
