<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <div v-show="message" role="alert">
        <p class="clinic-input-error">
            {{ message }}
        </p>
    </div>
</template>

<style scoped>
:where(.clinic-input-error) {
    margin: 0;
    font-size: var(--clinic-text-sm);
    font-weight: 500;
    line-height: 1.45;
    color: var(--bs-danger-text-emphasis);
}
</style>
