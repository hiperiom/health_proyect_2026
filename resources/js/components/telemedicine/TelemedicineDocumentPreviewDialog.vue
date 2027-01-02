<script setup lang="ts">
import ClinicalDocumentPreviewDialog from '@/components/medical_consultation/ClinicalDocumentPreviewDialog.vue';
import type {
    TelemedicineCertificate,
    TelemedicinePrescription,
    TelemedicineSessionDto,
} from '@/types/telemedicine';

defineProps<{
    open: boolean;
    session: TelemedicineSessionDto;
    prescription: TelemedicinePrescription | null;
    certificate: TelemedicineCertificate | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();
</script>

<template>
    <ClinicalDocumentPreviewDialog
        :open="open"
        mode="virtual"
        :specialty-name="session.specialty_name"
        :consultation-code="session.booking_code || session.code"
        :patient-name="session.patient.name"
        :patient-email="session.patient.email"
        :patient-record-number="
            session.patient.medical_record_number ||
            session.medical_history_snapshot.mrn ||
            null
        "
        :doctor-name="session.doctor.name"
        :prescription="prescription"
        :certificate="certificate"
        @update:open="emit('update:open', $event)"
    />
</template>
