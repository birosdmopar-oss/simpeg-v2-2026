<script setup lang="ts">
/**
 * Tab — dua bentuk yang muncul di redesign:
 *  - `underline`: "Kehadiran Saya / Kehadiran Tim" (§4.2.1) dan "Pertanyaan Umum / Panduan Pengguna" (§4.2.4).
 *  - `pill`     : menu riwayat Detail Pegawai, tab aktif berlatar primary-subtle #EEF1FE + teks navy (CR-194; dulu
 *                 kuning #FFC043, §4.1.6).
 *
 * Reusable. Pola WAI-ARIA tablist: panah kiri/kanan berpindah tab, tab aktif saja yang fokusable.
 */
import { computed, ref, watch } from 'vue'

export type TabItem = { value: string; label: string; badge?: string | number }

const props = withDefaults(
  defineProps<{
    modelValue: string
    items: TabItem[]
    variant?: 'underline' | 'pill'
    ariaLabel?: string
  }>(),
  { variant: 'underline', ariaLabel: 'Tab' },
)

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const tabRefs = ref<HTMLButtonElement[]>([])
watch(
  () => props.items.length,
  () => {
    tabRefs.value = []
  },
)

const activeIndex = computed(() => props.items.findIndex((item) => item.value === props.modelValue))

function move(delta: number): void {
  const next = (activeIndex.value + delta + props.items.length) % props.items.length
  emit('update:modelValue', props.items[next].value)
  tabRefs.value[next]?.focus()
}
</script>

<template>
  <div
    role="tablist"
    :aria-label="ariaLabel"
    class="flex items-center gap-1 overflow-x-auto scrollbar-slim"
    :class="variant === 'underline' ? 'border-b border-v5-border-subtle' : ''"
    @keydown.left.prevent="move(-1)"
    @keydown.right.prevent="move(1)"
  >
    <button
      v-for="(item, index) in items"
      :key="item.value"
      :ref="(el) => { if (el) tabRefs[index] = el as HTMLButtonElement }"
      type="button"
      role="tab"
      :aria-selected="item.value === modelValue"
      :tabindex="item.value === modelValue ? 0 : -1"
      class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
      :class="[
        variant === 'underline'
          ? [
              'border-b-2 px-4 py-2.5 text-[0.875rem]',
              item.value === modelValue
                ? 'border-brand-tertiary text-brand-tertiary'
                : 'border-transparent text-v5-text-muted hover:text-v5-text',
            ]
          : [
              'rounded-full border px-4 py-1.5 text-[0.8125rem]',
              item.value === modelValue
                ? 'border-brand-tertiary/40 bg-brand-secondary font-semibold text-brand-primary'
                : 'border-transparent text-v5-text-secondary hover:bg-slate-100',
            ],
      ]"
      @click="emit('update:modelValue', item.value)"
    >
      {{ item.label }}
      <span v-if="item.badge !== undefined" class="rounded-full bg-slate-100 px-1.5 text-caption text-v5-text-secondary">
        {{ item.badge }}
      </span>
    </button>
  </div>
</template>
