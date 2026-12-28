<script setup lang="ts">
/**
 * Pemilih kandidat petugas (K-40 = B, AC-D10.4): pola pencarian Registrasi (`PilihPegawaiDisiplin`) — kotak cari server
 * `GET pengaturan/petugas/kandidat?q=&peran=` (min. 3 huruf, maks 6 hasil, "jabatan · unit" di baris kedua, daftar ke bawah);
 * sesudah memilih, kotak diganti kartu pegawai (nama, NIP, jabatan, unit) + "Ganti". Tanpa input NIP polos.
 */
import { nextTick, ref } from 'vue'

import { UiButton, UiPencarianServer, type SaranServer } from '@/shared/ui'

import { disiplinService } from '../../services/disiplin.service'
import type { KandidatPetugas, PeranPetugas } from '../../types'

const props = withDefaults(defineProps<{ kandidat: KandidatPetugas | null; peran: PeranPetugas; error?: string; testid: string }>(), { error: '' })
const emit = defineEmits<{ 'update:kandidat': [kandidat: KandidatPetugas | null] }>()

let hasil: KandidatPetugas[] = []
const akar = ref<HTMLElement | null>(null)

const keterangan = (k: KandidatPetugas): string => [k.jabatan, k.unit].filter(Boolean).join(' · ')

async function cari(kata: string): Promise<SaranServer[]> {
  hasil = await disiplinService.kandidatPetugas(kata, props.peran)
  return hasil.map((k) => ({ value: String(k.id_pengguna), label: `${k.nama ?? k.label}${k.nip ? ` · ${k.nip}` : ''}`, keterangan: keterangan(k) || undefined }))
}

function pilih(id: string): void {
  const k = hasil.find((h) => String(h.id_pengguna) === id)
  if (k) emit('update:kandidat', k)
}

async function ganti(): Promise<void> {
  emit('update:kandidat', null)
  await nextTick()
  akar.value?.querySelector<HTMLInputElement>('input[role="combobox"]')?.focus()
}
</script>

<template>
  <div ref="akar" :data-testid="testid">
    <div
      v-if="kandidat"
      class="rounded-lg border bg-slate-50 p-3 text-sm"
      :class="error ? 'border-v5-error' : 'border-slate-200'"
      role="group"
      :aria-label="`Pegawai: ${kandidat.nama ?? kandidat.label}`"
      :data-testid="`${testid}-kartu`"
    >
      <p class="mb-1 text-[0.8125rem] text-v5-text">Pegawai</p>
      <div class="flex flex-wrap items-start justify-between gap-2">
        <p>
          <span class="font-semibold text-slate-900">{{ kandidat.nama ?? kandidat.label }}</span>
          <span v-if="kandidat.nip" class="ml-2 font-mono text-xs text-slate-500">{{ kandidat.nip }}</span>
        </p>
        <UiButton variant="secondary" appearance="outline" size="sm" aria-label="Ganti pegawai" :data-testid="`${testid}-ganti`" @click="ganti">Ganti</UiButton>
      </div>
      <dl class="mt-2 grid gap-1 sm:grid-cols-[7rem_1fr]">
        <dt class="text-slate-500">Jabatan</dt>
        <dd class="text-slate-900">{{ kandidat.jabatan || '—' }}</dd>
        <dt class="text-slate-500">Unit kerja</dt>
        <dd class="text-slate-900">{{ kandidat.unit || '—' }}</dd>
      </dl>
      <p v-if="error" role="alert" class="mt-1 text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</p>
    </div>
    <template v-else>
      <UiPencarianServer
        :cari="cari"
        label="Cari pegawai di SIMPEG"
        label-terlihat
        required
        :invalid="!!error"
        placeholder="Ketik minimal 3 huruf nama atau NIP"
        teks-petunjuk="Ketik minimal 3 huruf nama atau NIP pegawai. Hanya akun pegawai aktif yang belum ditugaskan pada peran ini."
        teks-memuat="Mencari pegawai di SIMPEG..."
        teks-kosong="Tidak ada pegawai yang cocok atau semuanya sudah ditugaskan."
        teks-galat="Pencarian pegawai gagal. Coba lagi."
        :testid="`${testid}-cari`"
        tetap-di-bawah
        @pilih="pilih"
      />
      <span v-if="error" role="alert" class="block text-caption text-danger" :data-testid="`${testid}-galat`">{{ error }}</span>
    </template>
  </div>
</template>
