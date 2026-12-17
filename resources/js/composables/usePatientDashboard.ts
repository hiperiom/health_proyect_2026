import { ref } from 'vue';

const patientSearchQuery = ref('');
const healthSummaryOpen = ref(false);
const mobileSearchOpen = ref(false);

export function usePatientDashboardState() {
    function openHealthSummary(): void {
        healthSummaryOpen.value = true;
    }

    function closeHealthSummary(): void {
        healthSummaryOpen.value = false;
    }

    function toggleMobileSearch(): void {
        mobileSearchOpen.value = !mobileSearchOpen.value;
    }

    function clearSearch(): void {
        patientSearchQuery.value = '';
    }

    return {
        patientSearchQuery,
        healthSummaryOpen,
        mobileSearchOpen,
        openHealthSummary,
        closeHealthSummary,
        toggleMobileSearch,
        clearSearch,
    };
}
