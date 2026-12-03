<script setup lang="ts">
/**
 * Kepala kolom tabel yang bisa diurutkan (CR-216; Figma B-20 Daftar Pegawai "Urut lewat judul kolom"). Merender `<th
 * scope="col">` sendiri supaya `aria-sort` berada di elemen yang benar; kelas/atribut pemanggil diteruskan ke `<th>`.
 *
 * - `sortable` (bawaan true): isi berupa `<button>` (Tab, Enter/Spasi) berlabel judul kolom + ikon arah. Klik memancarkan
 *   `sort`; pemanggil yang menentukan kunci dan arah berikutnya (komponen ini tidak menyimpan keadaan).
 * - `active` + `order`: kolom yang sedang dipakai mengurutkan → `aria-sort="ascending" | "descending"` dan ikon panah
 *   naik/turun; kolom lain yang bisa diurutkan → `aria-sort="none"` dan ikon dua arah redup.
 * - `sortable=false`: teks biasa tanpa tombol dan tanpa `aria-sort` (kolom yang tidak punya kunci urut di server).
 */
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next'
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    label: string
    sortable?: boolean
    active?: boolean
    order?: 'asc' | 'desc'
    testid?: string
  }>(),
  { sortable: true, active: false, order: 'asc', testid: undefined },
)

const emit = defineEmits<{ sort: [] }>()

const ariaSort = computed(() => {
  if (!props.sortable) return undefined
  if (!props.active) return 'none'
  return props.order === 'asc' ? 'ascending' : 'descending'
})
</script>

<template>
  <th scope="col" :aria-sort="ariaSort" data-ui="sortable-th">
    <button
      v-if="sortable"
      type="button"
      class="-mx-1 inline-flex items-center gap-1 rounded-v5-sm px-1 text-left font-[inherit] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
      :class="active ? 'text-brand-primary' : 'hover:text-brand-primary'"
      :data-testid="testid"
      @click="emit('sort')"
    >
      <span>{{ label }}</span>
      <ArrowUp v-if="active && order === 'asc'" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" data-ikon="naik" />
      <ArrowDown v-else-if="active" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" data-ikon="turun" />
      <ArrowUpDown v-else class="h-3.5 w-3.5 shrink-0 text-v5-text-muted" aria-hidden="true" data-ikon="netral" />
    </button>
    <template v-else>{{ label }}</template>
  </th>
</template>
