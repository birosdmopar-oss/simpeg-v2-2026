<script setup lang="ts">
/**
 * Tab — dua bentuk yang muncul di redesign:
 *  - `underline`: "Kehadiran Saya / Kehadiran Tim" (§4.2.1) dan "Pertanyaan Umum / Panduan Pengguna" (§4.2.4).
 *  - `pill`     : menu riwayat Detail Pegawai, tab aktif berlatar primary-subtle #EEF1FE + teks navy (CR-194; dulu
 *                 kuning #FFC043, §4.1.6).
 *  - `underline-v5` (CR-229, putusan Horii P-25 07-12): tab bergaris bawah Figma V5 Fase 3 (Kelola Data / Detail
 *                 Pegawai, frame `2428:16478`): garis dasar tipis, tab aktif teks navy tebal + garis bawah navy 2px, tab
 *                 lain teks sekunder. Varian terpisah supaya tab `underline` modul lain tidak berubah.
 *
 * Reusable. Pola WAI-ARIA tablist: panah kiri/kanan berpindah tab, Home/End ke tab pertama/terakhir (CR-229 R1), tab aktif
 * saja yang fokusable.
 *
 * CR-229 R1: `underline-v5` tanpa `-mb-px` — tablist ber-`overflow-x-auto` (overflow-y ikut auto) memotong garis aktif 2px
 * menjadi 1px; kini sama dengan varian `underline` lama (garis aktif 2px utuh di atas garis dasar).
 *
 * CR-245 (Figma Flow 17 "Tab Halaman" `2659:78128`): pada `underline-v5`, `badge` berupa angka dirender `UiCountBadge`
 * (lingkaran merah); badge itu `aria-hidden`, jadi tab diberi `aria-label` "<label>, n perlu perhatian" (pola lonceng
 * CR-212). Angka ≤ 0 tidak menampilkan badge. Varian lain dan badge teks tetap pil abu seperti sebelumnya.
 */
import { computed, ref, watch } from 'vue'

import UiCountBadge from './UiCountBadge.vue'

export type TabItem = { value: string; label: string; badge?: string | number }

const props = withDefaults(
  defineProps<{
    modelValue: string
    items: TabItem[]
    variant?: 'underline' | 'pill' | 'underline-v5'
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

function pilih(index: number): void {
  emit('update:modelValue', props.items[index].value)
  tabRefs.value[index]?.focus()
}

/** CR-245: angka badge merah (`underline-v5` + badge angka > 0), selain itu null. */
function angkaMerah(item: TabItem): number | null {
  if (props.variant !== 'underline-v5' || typeof item.badge !== 'number' || !Number.isFinite(item.badge)) return null
  return item.badge > 0 ? Math.floor(item.badge) : 0
}

function move(delta: number): void {
  pilih((activeIndex.value + delta + props.items.length) % props.items.length)
}
</script>

<template>
  <div
    role="tablist"
    :aria-label="ariaLabel"
    class="flex items-center gap-1 overflow-x-auto scrollbar-slim"
    :class="variant === 'underline' || variant === 'underline-v5' ? 'border-b border-v5-border-subtle' : ''"
    @keydown.left.prevent="move(-1)"
    @keydown.right.prevent="move(1)"
    @keydown.home.prevent="items.length && pilih(0)"
    @keydown.end.prevent="items.length && pilih(items.length - 1)"
  >
    <button
      v-for="(item, index) in items"
      :key="item.value"
      :ref="(el) => { if (el) tabRefs[index] = el as HTMLButtonElement }"
      type="button"
      role="tab"
      :aria-selected="item.value === modelValue"
      :tabindex="item.value === modelValue ? 0 : -1"
      :aria-label="(angkaMerah(item) ?? 0) > 0 ? `${item.label}, ${angkaMerah(item)} perlu perhatian` : undefined"
      class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
      :class="[
        variant === 'underline-v5'
          ? [
              'border-b-2 px-4 py-3 max-sm:px-3 text-[0.875rem] leading-5',
              item.value === modelValue
                ? 'border-brand-primary font-semibold text-brand-primary'
                : 'border-transparent text-v5-text-secondary hover:border-v5-border hover:text-v5-text',
            ]
          : variant === 'underline'
          ? [
              'border-b-2 px-4 py-2.5 max-sm:px-3 text-[0.875rem]',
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
      <UiCountBadge v-if="angkaMerah(item) !== null" :count="angkaMerah(item)" :testid="`ui-tabs-badge-${item.value}`" />
      <span v-else-if="item.badge !== undefined" class="rounded-full bg-slate-100 px-1.5 text-caption text-v5-text-secondary">
        {{ item.badge }}
      </span>
    </button>
  </div>
</template>
