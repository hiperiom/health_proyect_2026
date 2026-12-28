<script setup lang="ts">
import AdminRoleDashboardView from '@/components/dashboards/AdminRoleDashboardView.vue';
import type {
    AdminMetrics,
    AdminRecentAuditLog,
    AdminRecentUser,
} from '@/components/dashboards/AdminRoleDashboardView.vue';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            {
                title: 'Panel Principal',
                href: '/dashboard/administrador',
            },
        ],
    }),
});

defineProps<{
    metrics?: AdminMetrics;
    recentUsers?: AdminRecentUser[];
    recentAuditLogs?: AdminRecentAuditLog[];
}>();
</script>

<template>
    <AdminRoleDashboardView
        :metrics="metrics"
        :recent-users="recentUsers"
        :recent-audit-logs="recentAuditLogs"
    />
</template>
