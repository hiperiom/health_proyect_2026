<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { computed } from 'vue';

const props = defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();

const metrics = computed(() => {
    const p = props.event.payload;
    const list: Array<{ label: string; value: string; alert?: boolean }> = [];
    if (p.systolic_bp && p.diastolic_bp) {
        const high = Number(p.systolic_bp) >= 140 || Number(p.diastolic_bp) >= 90;
        list.push({
            label: 'Tensión Arterial',
            value: `${p.systolic_bp}/${p.diastolic_bp} mmHg`,
            alert: high,
        });
    }
    if (p.heart_rate != null) {
        list.push({
            label: 'Frec. Cardíaca',
            value: `${p.heart_rate} lpm`,
            alert: Number(p.heart_rate) > 100 || Number(p.heart_rate) < 55,
        });
    }
    if (p.respiratory_rate != null) {
        list.push({
            label: 'Frec. Resp.',
            value: `${p.respiratory_rate} rpm`,
        });
    }
    if (p.temperature_c != null) {
        list.push({
            label: 'Temperatura',
            value: `${p.temperature_c} °C`,
            alert: Number(p.temperature_c) >= 37.8,
        });
    }
    if (p.spo2 != null) {
        list.push({
            label: 'Saturación O₂',
            value: `${p.spo2}%`,
            alert: Number(p.spo2) < 94,
        });
    }
    if (p.weight_kg != null) {
        list.push({ label: 'Peso', value: `${p.weight_kg} kg` });
    }
    if (p.height_cm != null) {
        list.push({ label: 'Talla', value: `${p.height_cm} cm` });
    }
    if (p.bmi != null) {
        list.push({ label: 'IMC', value: `${p.bmi} kg/m²` });
    }
    if (p.glucose_mg_dl != null) {
        list.push({ label: 'Glucemia', value: `${p.glucose_mg_dl} mg/dL` });
    }
    if (p.pain_scale != null) {
        list.push({ label: 'Dolor (EVA)', value: `${p.pain_scale}/10` });
    }
    return list;
});
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div v-if="metrics.length > 0" class="ct-vital-grid">
            <div
                v-for="item in expanded ? metrics : metrics.slice(0, 5)"
                :key="item.label"
                class="ct-vital-cell"
                :class="{
                    'border-danger-subtle bg-danger-subtle text-danger-emphasis': item.alert,
                }"
            >
                <div class="clinic-text-xs text-body-secondary">{{ item.label }}</div>
                <div class="fw-bold clinic-text-sm">{{ item.value }}</div>
            </div>
        </div>
        <p v-if="expanded && event.payload.notes" class="mb-0 clinic-text-sm text-body-secondary">
            {{ event.payload.notes }}
        </p>
    </div>
</template>
