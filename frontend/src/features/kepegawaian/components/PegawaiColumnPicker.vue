<script setup lang="ts">
/**
 * Popup "Filter Kolom" Daftar Pegawai (§4.1.5, Gambar 20 & 21): tombol terbelah "Filter Kolom ▾" membuka panel
 * berisi pencarian kolom, "Pilih/batalkan semua kolom/hasil", daftar kolom dikelompokkan per huruf dalam dua lajur,
 * dan tutup (×). Saat mencari, judul berubah jadi "Hasil pencarian ditemukan" dan keadaan kosong menampilkan
 * "Tidak ada hasil ditemukan…" (teks Bahasa Indonesia sejak CR-150).
 * CR-204 (permintaan Horii 02-12): setiap centang/lepas kolom dan "Pilih/batalkan semua" langsung berlaku ke tabel
 * (emit `update:modelValue`, urutan mengikuti COLUMNS, kolom terkunci Nama/NIP selalu ikut); popover tetap terbuka
 * sehingga beberapa kolom bisa dicentang berturut-turut. Tombol "Terapkan Kolom" dihapus; tutup lewat × / Esc / klik di luar.
 * CR-215 (V5, visual saja): popup berjudul "Filter Kolom", lebar 340 px, daftar satu lajur; perilaku dan teks lain tetap.
 */
import { ChevronDown, X } from 'lucide-vue-next'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'radix-vue'
import { computed, ref, useId, watch } from 'vue'

import { UiButton, UiCheckbox, UiSearchInput } from '@/shared/ui'

import { COLUMNS, groupPickableColumns } from '../columns'

const props = defineProps<{ modelValue: string[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: string[]] }>()

const open = ref(false)
const idJudul = useId()
const query = ref('')
const draft = ref<Set<string>>(new Set(props.modelValue))

watch(open, (isOpen) => {
  if (isOpen) query.value = ''
})
// Pilihan selalu mengikuti nilai induk (mis. dipulihkan dari penyimpanan atau diubah dari luar).
watch(
  () => props.modelValue,
  (v) => {
    draft.value = new Set(v)
  },
)

const groups = computed(() => groupPickableColumns(query.value))
const listed = computed(() => groups.value.flatMap((g) => g.columns))
const searching = computed(() => query.value.trim() !== '')
const allChecked = computed(() => listed.value.length > 0 && listed.value.every((c) => draft.value.has(c.key)))

function toggle(key: string, checked: boolean): void {
  const next = new Set(draft.value)
  if (checked) next.add(key)
  else next.delete(key)
  terapkan(next)
}

function toggleAll(checked: boolean): void {
  const next = new Set(draft.value)
  for (const column of listed.value) {
    if (checked) next.add(column.key)
    else next.delete(column.key)
  }
  terapkan(next)
}

/** CR-204: langsung berlaku. Urutan mengikuti definisi COLUMNS; kolom terkunci (Nama/NIP) selalu ikut. */
function terapkan(next: Set<string>): void {
  draft.value = next
  emit(
    'update:modelValue',
    COLUMNS.filter((c) => c.locked || next.has(c.key)).map((c) => c.key),
  )
}
</script>

<template>
  <PopoverRoot v-model:open="open">
    <PopoverTrigger as-child>
      <UiButton variant="secondary" appearance="soft" class="w-full sm:w-auto" data-testid="column-picker-trigger" aria-haspopup="dialog">
        Filter Kolom
        <template #icon-right><ChevronDown class="h-4 w-4" aria-hidden="true" /></template>
      </UiButton>
    </PopoverTrigger>

    <PopoverPortal>
      <!-- CR-200 R1 (keputusan Horii 01-12): jarak aman 16 px dari tepi layar (collision-padding) dan tinggi dibatasi
           sisa ruang layar sehingga popover terlihat penuh dan bisa digulir di HP. -->
      <PopoverContent
        align="end"
        :side-offset="8"
        :collision-padding="16"
        class="z-50 flex max-h-[var(--radix-popover-content-available-height)] w-[min(21.25rem,calc(100vw-2rem))] flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-panel"
        data-testid="column-picker"
        :aria-labelledby="idJudul"
      >
        <div class="flex items-center justify-between gap-3 pb-3">
          <p :id="idJudul" class="text-[0.9375rem] font-semibold leading-6 text-v5-text" data-testid="column-picker-title">Filter Kolom</p>
          <button
            type="button"
            class="shrink-0 rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100"
            aria-label="Tutup"
            @click="open = false"
          >
            <X class="h-5 w-5" aria-hidden="true" />
          </button>
        </div>
        <!-- CR-200 (D1): kotak cari V5 (UiSearchInput, 38 px, radius V5) menggantikan input search bawaan. -->
        <div class="border-b border-slate-200 pb-3">
          <UiSearchInput v-model="query" placeholder="Cari kolom..." label="Cari kolom" class="w-full" data-testid="column-picker-search" />
        </div>

        <div class="scrollbar-slim max-h-80 min-h-0 flex-1 overflow-y-auto pt-3">
          <UiCheckbox
            :model-value="allChecked"
            :label="searching ? 'Pilih/batalkan semua hasil' : 'Pilih/batalkan semua kolom'"
            :disabled="listed.length === 0"
            @update:model-value="toggleAll"
          />

          <p class="mb-2 mt-4 text-overline uppercase text-v5-text-muted">
            {{ searching ? 'Hasil pencarian ditemukan' : 'Daftar kolom' }}
          </p>

          <p v-if="listed.length === 0" class="py-3 text-body2 text-slate-500" data-testid="column-picker-empty">
            Tidak ada hasil ditemukan...
          </p>

          <div v-else>
            <section v-for="group in groups" :key="group.letter" class="mb-3">
              <p class="mb-1 text-overline text-v5-text-muted">{{ group.letter }}</p>
              <ul class="space-y-2">
                <li v-for="column in group.columns" :key="column.key">
                  <UiCheckbox
                    :model-value="draft.has(column.key)"
                    :label="column.label"
                    @update:model-value="(v: boolean) => toggle(column.key, v)"
                  />
                </li>
              </ul>
            </section>
          </div>
        </div>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
