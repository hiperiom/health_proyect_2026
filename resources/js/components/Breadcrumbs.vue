<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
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

defineProps<Props>();
</script>

<template>
    <Breadcrumb class="clinic-breadcrumb-nav">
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
