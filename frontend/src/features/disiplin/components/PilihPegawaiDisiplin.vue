<script setup lang="ts">
/**
 * Pemilih pegawai terlapor/pelapor (K-35, CR-260; prototipe v28 `ac()` + `empCard()`): kotak cari server `GET disiplin/pegawai`
 * (min. 3 huruf, maks 6 hasil, debounce `UiPencarianServer`) yang menampilkan jabatan · unit di baris kedua; sesudah memilih,
 * kotak diganti kartu pegawai (nama, NIP, jabatan, unit) dengan tombol "Ganti". Data lengkap (pangkat, atasan, dst.) disalin
 * backend saat registrasi [I: endpoint hanya mengembalikan empat kolom].
 */
import { nextTick, ref } from 'vue'

import { UiButton, UiPencarianServer, type SaranServer } from '@/shared/ui'

import { disiplinService } from '../services/disiplin.service'
import type { PegawaiRingkas } from '../types'

const props = withDefaults(
  defineProps<{
    pegawai: PegawaiRingkas | null
    label: string
    untuk: 'terlapor' | 'pelapor'
    error?: string
    hint?: string
    testid: string
  }>(),
  { error: '', hint: '' },
)

const emit = defineEmits<{ 'update:pegawai': [pegawai: PegawaiRingkas | null] }>()

/** Hasil pencarian terakhir, untuk memetakan NIP pilihan ke data ringkasnya. */
let hasil: PegawaiRingkas[] = []
const akar = ref<HTMLElement | null>(null)

const keterangan = (p: PegawaiRingkas): string => [p.jabatan, p.unit].filter(Boolean).join(' · ')

async function cari(kata: string): Promise<SaranServer[]> {
  hasil = await disiplinService.cariPegawai(kata, props.untuk)
  return hasil.map((p) => ({ value: p.nip, label: `${p.nama} · ${p.nip}`, keterangan: keterangan(p) || undefined }))
}

function pilih(nip: string): void {
  const p = hasil.find((h) => h.nip === nip)
  if (p) emit('update:pegawai', p)
}

async function ganti(): Promise<void> {
  emit('update:pegawai', null)
  await nextTick()
  akar.value?.querySelector<HTMLInputElement>('input[role="combobox"]')?.focus()
}
</script>

<template>
  <div ref="akar" :data-testid="testid">
    <div
      v-if="pegawai"
      class="rounded-lg border bg-slate-50 p-3 text-sm"
      :data-testid="`${testid}-kartu`"
      role="group"
      :aria-label="`${label}: ${pegawai.nama}`"
      :class="error ? 'border-v5-error' : 'border-slate-200'"
    >
      <p class="mb-1 text-[0.8125rem] text-v5-text">{{ label }}</p>
      <div class="flex flex-wrap items-start justify-between gap-2">
        <p>
          <span class="font-semibold text-slate-900">{{ pegawai.nama }}</span>
          <span class="ml-2 font-mono text-xs text-slate-500">{{ pegawai.nip }}</span>
        </p>
        <UiButton variant="secondary" appearance="outline" size="sm" :aria-label="`Ganti ${label.toLowerCase()}`" :data-testid="`${testid}-ganti`" @click="ganti">
          Ganti
        </UiButton>
      </div>
      <dl class="mt-2 grid gap-1 sm:grid-cols-[7rem_1fr]">
        <dt class="text-slate-500">Jabatan</dt>
        <dd class="text-slate-900">{{ pegawai.jabatan || '—' }}</dd>
        <dt class="text-slate-500">Unit kerja</dt>
        <dd class="text-slate-900">{{ pegawai.unit || '—' }}</dd>
      </dl>
      <p class="mt-2 text-xs text-slate-500">Diambil otomatis dari SIMPEG; tidak dapat diubah di sini.</p>
      <p v-if="error" role="alert" class="mt-1 text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</p>
    </div>
    <template v-else>
      <UiPencarianServer
        :cari="cari"
        :label="label"
        label-terlihat
        required
        :invalid="!!error"
        placeholder="Ketik minimal 3 huruf nama atau NIP"
        teks-petunjuk="Ketik minimal 3 huruf nama atau NIP pegawai."
        teks-memuat="Mencari pegawai di SIMPEG..."
        teks-kosong="Tidak ada pegawai yang cocok."
        teks-galat="Pencarian pegawai gagal. Coba lagi."
        :testid="`${testid}-cari`"
        tetap-di-bawah
        @pilih="pilih"
      />
      <span v-if="error" role="alert" class="block text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</span>
      <span v-else-if="hint" class="block text-caption text-v5-text-muted">{{ hint }}</span>
    </template>
  </div>
</template>
