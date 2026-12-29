<script setup lang="ts">
/**
 * Tombol ekspor daftar yang seragam di semua halaman (Laporan Redesign §4.1.2, Gambar 14; CR-212 permintaan Horii 02-12:
 * pengguna langsung paham ini tombol apa, mengunduh format apa, dan isinya apa). Halaman menentukan `formats` sesuai
 * yang benar-benar tersedia; komponen ini hanya memilih, eksekusi ekspor tetap di halaman lewat event `select`.
 *
 * Pola (usulan reviewer CR-212, diputus Horii saat review):
 * - **Satu pilihan** → tombol langsung "Ekspor Excel" / "Ekspor PDF" / "Ekspor CSV" berikon unduh, tooltip format + isi
 *   ("Excel (.xlsx): Daftar tag", terhubung `aria-describedby`).
 * - **Lebih dari satu** (format atau varian) → tombol "Ekspor" ber-chevron membuka menu; tiap item dua baris (CR-265, putusan
 *   Horii 14-12): baris utama "<Format> (.<ekst>)" (mis. "Excel (.xlsx)") dan di bawahnya keterangan kecil abu (huruf awal
 *   kapital), tanpa tanda "—". Nama aksesibel item = format + keterangan.
 * - Item boleh `disabled` (mis. PDF terkunci karena terlalu banyak baris; alasannya ditulis halaman di dekat tombol).
 * - `select` memancarkan `(key, id)`; `id` membedakan varian berformat sama (bawaan = `key`).
 * - `label` per format hanya untuk kasus khusus; bawaannya disusun dari `key` + `isi` supaya polanya sama di semua tabel.
 */
import { ChevronDown, Download, FileSpreadsheet, FileText } from 'lucide-vue-next'
import { DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuTrigger } from 'radix-vue'
import { computed } from 'vue'

import UiButton from './UiButton.vue'
import UiTooltip from './UiTooltip.vue'

export type ExportFormat = {
  key: 'pdf' | 'xlsx' | 'csv'
  /** Pembeda varian berformat sama (mis. 'ringkas' / 'harian'); bawaan = `key`. */
  id?: string
  /** Isi/varian berkas, mis. "Kolom tampil sesuai filter". */
  isi?: string
  /** Teks item penuh (kasus khusus); bawaan disusun dari `key` + `isi`. */
  label?: string
  disabled?: boolean
}

const props = withDefaults(
  defineProps<{ formats?: ExportFormat[]; label?: string; disabled?: boolean; loading?: boolean; testid?: string }>(),
  {
    formats: () => [{ key: 'pdf' }],
    label: 'Ekspor',
    disabled: false,
    loading: false,
    testid: 'export-trigger',
  },
)

const emit = defineEmits<{ select: [format: ExportFormat['key'], id: string] }>()

const NAMA_FORMAT: Record<ExportFormat['key'], string> = { pdf: 'PDF', xlsx: 'Excel', csv: 'CSV' }

const kapital = (t: string): string => (t === '' ? t : t.charAt(0).toUpperCase() + t.slice(1))

/** Baris utama item: "Excel (.xlsx)" (atau `label` kasus khusus yang dipakai apa adanya). */
function utamaItem(f: ExportFormat): string {
  return f.label ?? `${NAMA_FORMAT[f.key]} (.${f.key})`
}

/** Keterangan kecil di bawahnya (huruf awal kapital); kosong bila `label` khusus dipakai atau isi kosong. */
function keteranganItem(f: ExportFormat): string {
  return f.label ? '' : kapital(f.isi ?? '')
}

const tunggal = computed(() => (props.formats.length === 1 ? props.formats[0] : null))
const tooltipTunggal = computed(() => {
  const f = tunggal.value
  if (!f) return ''
  const utama = `${NAMA_FORMAT[f.key]} (.${f.key})`
  return f.isi ? `${utama}: ${kapital(f.isi)}` : utama
})

function pilih(f: ExportFormat): void {
  if (props.disabled || props.loading || f.disabled) return
  emit('select', f.key, f.id ?? f.key)
}
</script>

<template>
  <!-- CR-212 R1: tombol tunggal nonaktif dibungkus span supaya tooltip tetap muncul saat hover (tombol disabled tidak
       menerima event pointer). -->
  <UiTooltip v-if="tunggal && (disabled || tunggal.disabled)" :content="tooltipTunggal">
    <span class="inline-flex" data-ui="ekspor-nonaktif">
      <UiButton variant="secondary" appearance="soft" disabled :data-testid="testid" :data-format="tunggal.key">
        <template #icon-left><Download class="h-4 w-4" aria-hidden="true" /></template>
        Ekspor {{ NAMA_FORMAT[tunggal.key] }}
      </UiButton>
    </span>
  </UiTooltip>
  <UiTooltip v-else-if="tunggal" :content="tooltipTunggal">
    <UiButton
      variant="secondary"
      appearance="soft"
      :disabled="disabled || tunggal.disabled"
      :loading="loading"
      :data-testid="testid"
      :data-format="tunggal.key"
      @click="pilih(tunggal)"
    >
      <template #icon-left><Download class="h-4 w-4" aria-hidden="true" /></template>
      Ekspor {{ NAMA_FORMAT[tunggal.key] }}
    </UiButton>
  </UiTooltip>

  <DropdownMenuRoot v-else :modal="false">
    <DropdownMenuTrigger as-child>
      <UiButton variant="secondary" appearance="soft" :disabled="disabled" :loading="loading" :data-testid="testid">
        <template #icon-left><Download class="h-4 w-4" aria-hidden="true" /></template>
        {{ label }}
        <ChevronDown class="-mr-1 h-4 w-4" aria-hidden="true" />
      </UiButton>
    </DropdownMenuTrigger>

    <DropdownMenuPortal>
      <DropdownMenuContent
        align="end"
        :side-offset="6"
        :collision-padding="24"
        class="z-50 min-w-44 max-w-[min(24rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-1 text-body2 shadow-panel"
        data-testid="export-menu"
      >
        <DropdownMenuItem
          v-for="format in formats"
          :key="format.id ?? format.key"
          class="flex cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-slate-700 outline-none data-[disabled]:cursor-not-allowed data-[highlighted]:bg-slate-100 data-[disabled]:text-slate-400"
          :disabled="format.disabled"
          :data-format="format.key"
          :data-id="format.id ?? format.key"
          @select="pilih(format)"
        >
          <FileText v-if="format.key === 'pdf'" class="h-4 w-4 shrink-0 text-danger" aria-hidden="true" />
          <FileSpreadsheet v-else class="h-4 w-4 shrink-0 text-success-strong" aria-hidden="true" />
          <span class="min-w-0">
            <span class="block text-body2 text-slate-700" data-ui="ekspor-utama">{{ utamaItem(format) }}</span>
            <template v-if="keteranganItem(format)">{{ ' ' }}<span class="block text-[0.75rem] leading-4 text-slate-500" data-ui="ekspor-keterangan">{{ keteranganItem(format) }}</span></template>
          </span>
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenuPortal>
  </DropdownMenuRoot>
</template>
