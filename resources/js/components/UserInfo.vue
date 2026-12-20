<script setup lang="ts">
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import type { User } from '@/types';

type Props = {
    user: User;
    showEmail?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    showEmail: false,
});

const { getInitials } = useInitials();

const showAvatar = computed(
    () => props.user.avatar && props.user.avatar !== '',
);
</script>

<template>
    <Avatar class="rounded-3">
        <AvatarImage v-if="showAvatar" :src="user.avatar!" :alt="user.name" />
        <AvatarFallback class="rounded-3 text-body-emphasis">
            {{ getInitials(user.name) }}
        </AvatarFallback>
    </Avatar>

    <div class="clinic-user-info-text clinic-sidebar-collapsed-hide flex-grow-1 text-start lh-sm min-w-0">
        <span class="text-truncate fw-medium clinic-text-sm text-body">{{
            user.name
        }}</span>
        <span
            v-if="showEmail"
            class="text-truncate text-body-secondary clinic-text-xs"
            >{{ user.email }}</span
        >
    </div>
</template>
