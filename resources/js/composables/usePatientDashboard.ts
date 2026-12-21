import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index as patientDashboardIndex } from '@/routes/patient-dashboard';

export type PatientMobileSection = 'home' | 'promotions';

const healthSummaryOpen = ref(false);
const mobileSection = ref<PatientMobileSection>('home');
const hasPromotions = ref(false);

export function usePatientDashboardState() {
    function openHealthSummary(): void {
        healthSummaryOpen.value = true;
    }

    function closeHealthSummary(): void {
        healthSummaryOpen.value = false;
    }

    function setHasPromotions(value: boolean): void {
        hasPromotions.value = value;
    }

    function selectMobileHome(isOnDashboard = true): void {
        mobileSection.value = 'home';

        if (isOnDashboard) {
            if (typeof window !== 'undefined') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            return;
        }

        router.visit(patientDashboardIndex().url);
    }

    function selectMobilePromotions(isOnDashboard = true): void {
        mobileSection.value = 'promotions';

        if (isOnDashboard) {
            if (typeof window !== 'undefined') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }

            return;
        }

        router.visit(patientDashboardIndex().url);
    }

    return {
        healthSummaryOpen,
        openHealthSummary,
        closeHealthSummary,
        mobileSection,
        hasPromotions,
        setHasPromotions,
        selectMobileHome,
        selectMobilePromotions,
    };
}
