<script setup lang="ts">
/**
 * CR-304 — kartu read-only data pegawai di form Ajukan/Ubah Cuti (menggantikan teks "NIP terpilih", K-12). Semua nilai dari
 * `GET cuti/opsi` (`pegawai` + `saldo`); Masa Kerja = nilai yang sama dengan aturan jenis cuti (CR-303, sejak TMT CPNS).
 * FE tidak menghitung apa pun. Figma kartu ini belum ada → ikut pola blok data V5 di detail cuti (`CutiDetailPage`).
 * Slot `aksi` (kanan atas) dipakai form untuk tautan "Ganti pegawai" (Super Admin).
 */
import { computed } from 'vue'

import type { PegawaiCutiOpsi, SaldoCutiOpsi } from '../types'

const props = defineProps<{ pegawai: PegawaiCutiOpsi; saldo: SaldoCutiOpsi | null }>()

const pangkatGol = computed(() => {
  const { pangkat, golongan } = props.pegawai
  if (pangkat && golongan) return `${pangkat} (${golongan})`
  return pangkat ?? golongan ?? '—'
})
const masaKerja = computed(() => `${props.pegawai.masa_kerja.tahun} tahun ${props.pegawai.masa_kerja.bulan} bulan`)
const sisaSaldo = computed(() => (props.saldo ? `${props.saldo.saldo_tahun_ini} hari (${props.saldo.tahun})` : '—'))

const DT = 'text-[0.75rem] leading-4 text-v5-text-muted'
const DD = 'mt-0.5 text-[0.875rem] font-medium leading-5 text-v5-text [overflow-wrap:anywhere]'
</script>

<template>
  <section class="rounded-v5-lg border border-v5-border-subtle bg-white/70 p-4" aria-labelledby="kartu-pegawai-cuti-judul" data-testid="cuti-kartu-pegawai">
    <div class="mb-3 flex items-start justify-between gap-3">
      <h3 id="kartu-pegawai-cuti-judul" class="text-[0.875rem] font-semibold text-v5-text">Data Pegawai</h3>
      <slot name="aksi" />
    </div>
    <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
      <div><dt :class="DT">Nama</dt><dd :class="DD" data-testid="cuti-kartu-nama">{{ pegawai.nama }}</dd></div>
      <div><dt :class="DT">NIP</dt><dd :class="[DD, 'tabular-nums']" data-testid="cuti-kartu-nip">{{ pegawai.nip }}</dd></div>
      <div><dt :class="DT">Jabatan</dt><dd :class="DD">{{ pegawai.jabatan ?? '—' }}</dd></div>
      <div><dt :class="DT">Pangkat/Gol</dt><dd :class="DD" data-testid="cuti-kartu-pangkat">{{ pangkatGol }}</dd></div>
      <div><dt :class="DT">Satker</dt><dd :class="DD">{{ pegawai.satker ?? '—' }}</dd></div>
      <div><dt :class="DT">Masa Kerja</dt><dd :class="DD" data-testid="cuti-kartu-masa-kerja">{{ masaKerja }}</dd></div>
      <div><dt :class="DT">Sisa Saldo Cuti Tahunan</dt><dd :class="DD" data-testid="cuti-kartu-saldo">{{ sisaSaldo }}</dd></div>
    </dl>
  </section>
</template>
