<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
import { Printer } from '@lucide/vue';

defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 clinic-text-xs">
                <thead>
                    <tr>
                        <th>Medicamento</th>
                        <th>Dosis</th>
                        <th>Frecuencia</th>
                        <th v-if="expanded">Duración</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in expanded ? (event.payload.items || []) : (event.payload.items || []).slice(0, 2)"
                        :key="item.id || item.medication_name"
                    >
                        <td>
                            <div class="fw-semibold text-body">{{ item.medication_name }}</div>
                            <div v-if="expanded && item.instructions" class="text-body-secondary">
                                {{ item.instructions }}
                            </div>
                        </td>
                        <td>{{ item.dosage }} <span v-if="item.route" class="text-body-secondary">({{ item.route }})</span></td>
                        <td>{{ item.frequency }}</td>
                        <td v-if="expanded">{{ item.duration_days ? `${item.duration_days} días` : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="expanded && event.payload.general_instructions" class="mb-0 clinic-text-sm text-body-secondary">
            <strong>Indicaciones:</strong> {{ event.payload.general_instructions }}
        </p>

        <div v-if="event.print_url" class="pt-1">
            <a
                :href="event.print_url"
                target="_blank"
                rel="noopener"
                class="btn btn-outline-primary btn-sm ct-touch-btn"
                @click.stop
            >
                <Printer :size="15" aria-hidden="true" />
                Imprimir / Descargar Récipe
            </a>
        </div>
    </div>
</template>
