<script setup lang="ts">
/**
 * CR-350 (Kelola Data V2, 16 frame "Riwayat · <jenis> · Detail" `2996:*`; putusan Horii Q-350-1): dialog BACA-SAJA
 * "Detail <judul jenis>" dari item ⋮ "Lihat detail". Isinya isian konfigurasi jenis (`fields`, hanya yang tampil menurut
 * `showWhen` terhadap nilai baris) dalam dua kolom, lalu chip lampiran (`lampiran` konfigurasi) yang membuka dialog
 * Lampiran yang sudah ada, dan tombol Tutup. Tanpa API baru: nilai dari baris daftar; isian rujukan (`ref`) memakai nama
 * yang ikut dikirim server di baris (mis. `id_provinsi` → `provinsi`), bila tidak ada → nilai mentah.
 */
import { Paperclip, X } from 'lucide-vue-next'
import { computed } from 'vue'

import { UiButton, UiFormDialog } from '@/shared/ui'

import type { RiwayatRow } from '../types'

import { fieldVisible, formatRibuan, type FieldDef, type RiwayatJenisConfig } from './riwayat.config'

const props = defineProps<{ open: boolean; config: RiwayatJenisConfig; row: RiwayatRow | null; adaLampiran: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; lampiran: [] }>()

const KOSONG = '—'

const nilai = computed<Record<string, string>>(() => {
  const r = props.row ?? {}
  return Object.fromEntries(Object.entries(r).map(([k, v]) => [k, v === null || v === undefined ? '' : Array.isArray(v) ? v.join(', ') : String(v)]))
})

function tanggal(v: string): string {
  const d = new Date(`${v.slice(0, 10)}T00:00:00`)
  return Number.isNaN(d.getTime()) ? v : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
}

/** Nama rujukan yang ikut dikirim server untuk isian `id_xxx` (kolom tampilan daftar), mis. `provinsi`, `nama_xxx`. */
function namaRujukan(f: FieldDef): string {
  const dasar = f.name.replace(/^id_/, '')
  for (const k of [dasar, `nama_${dasar}`, `${dasar}_nama`, `nm_${dasar}`, `${dasar}_singkat`]) {
    const v = nilai.value[k]
    if (k !== f.name && v) return v
  }
  return ''
}

function tampil(f: FieldDef): string {
  // CR-355 (T-14): isian mentah (mis. sub rumpun) tidak ada di baris; nilainya tersimpan sebagai teks di kolom `loadFrom`.
  if (f.loadFrom) return (nilai.value[f.loadFrom.kolom] ?? '').split(f.loadFrom.pemisah).filter(Boolean).join(', ') || KOSONG
  const v = nilai.value[f.name] ?? ''
  if (v === '') return KOSONG
  if (f.type === 'select') return f.options?.find((o) => o.value === v)?.label ?? v
  if (f.type === 'date') return tanggal(v)
  if (f.type === 'ref') return (f.extraOptions ?? []).find((o) => o.value === v)?.label ?? (namaRujukan(f) || v)
  if (f.ribuan) return formatRibuan(v)
  return v
}

const isian = computed(() => (props.row ? props.config.fields.filter((f) => fieldVisible(f, nilai.value)) : []))
const lampiran = computed(() => (props.adaLampiran ? (props.config.lampiran ?? []) : []))
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`Detail ${config.title}`"
    size="lg"
    :testid="`riwayat-detail-${config.jenis}`"
    @update:open="emit('update:open', $event)"
  >
    <dl class="grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2" data-testid="riwayat-detail-isi">
      <div v-for="f in isian" :key="f.name" :class="f.type === 'textarea' ? 'sm:col-span-2' : ''" :data-isian="f.name">
        <dt class="text-[0.8125rem] leading-5 text-v5-text-muted">{{ f.label }}</dt>
        <dd class="mt-0.5 whitespace-pre-line break-words text-[0.875rem] leading-[1.375rem] text-v5-text">{{ tampil(f) }}</dd>
      </div>
    </dl>

    <section v-if="lampiran.length > 0" class="mt-5" data-testid="riwayat-detail-lampiran">
      <h3 class="text-[0.8125rem] font-semibold leading-5 text-v5-text">Lampiran</h3>
      <div class="mt-2 flex flex-wrap gap-2">
        <button
          v-for="l in lampiran"
          :key="l.id_riwayat"
          type="button"
          class="inline-flex items-center gap-1.5 rounded-v5-md border border-brand-tertiary/25 bg-brand-secondary px-3 py-1.5 text-[0.8125rem] leading-5 text-v5-text transition hover:border-brand-tertiary/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
          :data-lampiran="l.id_riwayat"
          @click="emit('lampiran')"
        >
          <Paperclip class="h-3.5 w-3.5 text-v5-text-muted" aria-hidden="true" />
          {{ l.label }}
        </button>
      </div>
    </section>

    <template #footer="{ tutup }">
      <UiButton variant="secondary" data-testid="riwayat-detail-tutup" @click="tutup">
        <template #icon-left><X class="h-4 w-4" aria-hidden="true" /></template>
        Tutup
      </UiButton>
    </template>
  </UiFormDialog>
</template>
