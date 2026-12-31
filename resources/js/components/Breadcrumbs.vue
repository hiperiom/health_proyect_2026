<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft } from '@lucide/vue';
import { computed } from 'vue';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

type Props = {
    breadcrumbs: BreadcrumbItemType[];
};

const props = defineProps<Props>();

const parentBreadcrumb = computed<BreadcrumbItemType | null>(() => {
    if (props.breadcrumbs.length < 2) {
        return null;
    }

    return props.breadcrumbs[props.breadcrumbs.length - 2] ?? null;
});
</script>

<template>
    <Breadcrumb class="clinic-breadcrumb-nav d-flex align-items-center gap-1">
        <Link
            v-if="parentBreadcrumb"
            :href="parentBreadcrumb.href"
            class="clinic-mobile-back-btn d-inline-flex d-md-none"
            :aria-label="`Volver a ${parentBreadcrumb.title}`"
            :title="`Volver a ${parentBreadcrumb.title}`"
        >
            <ChevronLeft :size="18" aria-hidden="true" />
        </Link>
        <BreadcrumbList class="clinic-breadcrumb-list">
            <template v-for="(item, index) in breadcrumbs" :key="index">
                <BreadcrumbItem
                    :class="
                        index === breadcrumbs.length - 1
                            ? 'd-inline-flex align-items-center min-w-0'
                            : 'd-none d-md-inline-flex align-items-center flex-shrink-0'
                    "
                >
                    <template v-if="index === breadcrumbs.length - 1">
                        <BreadcrumbPage
                            class="clinic-breadcrumb-current text-truncate d-block"
                            :title="item.title"
                            >{{ item.title }}</BreadcrumbPage
                        >
                    </template>
                    <template v-else>
                        <BreadcrumbLink as-child>
                            <Link :href="item.href" class="text-nowrap">{{
                                item.title
                            }}</Link>
                        </BreadcrumbLink>
                    </template>
                </BreadcrumbItem>
                <BreadcrumbSeparator
                    v-if="index !== breadcrumbs.length - 1"
                    class="d-none d-md-inline-flex align-items-center flex-shrink-0"
                />
            </template>
        </BreadcrumbList>
    </Breadcrumb>
</template>
