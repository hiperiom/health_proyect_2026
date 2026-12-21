<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { Loader2Icon } from "@lucide/vue"
import { cn } from "@/lib/utils"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <Loader2Icon
    role="status"
    aria-label="Cargando"
    :class="cn('clinic-spinner', props.class)"
  />
</template>

<style scoped>
:where(.clinic-spinner) {
  width: 1rem;
  height: 1rem;
  flex-shrink: 0;
  animation: clinic-spinner-rotate 0.8s linear infinite;
}

@keyframes clinic-spinner-rotate {
  to {
    transform: rotate(360deg);
  }
}

@media (prefers-reduced-motion: reduce) {
  :where(.clinic-spinner) {
    animation: none;
    opacity: 0.85;
  }
}
</style>
