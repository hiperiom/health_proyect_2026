import { ref } from 'vue';

const patientSearchQuery = ref('');
const healthSummaryOpen = ref(false);

export function usePatientDashboardState() {
    function openHealthSummary(): void {
        healthSummaryOpen.value = true;
    }

    function closeHealthSummary(): void {
        healthSummaryOpen.value = false;
    }

    function clearSearch(): void {
        patientSearchQuery.value = '';
    }

    return {
        patientSearchQuery,
        healthSummaryOpen,
        openHealthSummary,
        closeHealthSummary,
        clearSearch,
    };
}
