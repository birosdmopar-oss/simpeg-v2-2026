<script setup lang="ts">
/**
 * Tabel Rekap Tukin densitas tinggi (PRD 5C §7.4; 16 kolom): urutan kolom mengikuti XLSX rekap (PRD 5B §7.3.4) —
 * NO, NAMA, NIP, UNIT ES.I, UNIT ES.II, JUMLAH PENGURANGAN (%) TL/PSW/TK/TA/CUTI/TB, TOTAL PRESENSI, TOTAL SKP, TOTAL
 * POTONGAN, KETERANGAN. Kolom No/Nama/NIP menempel di kiri saat digulir (`col-sticky-kiri`), header menempel di atas
 * (`table-fill`), angka rata kanan. Tanpa warna baris (legacy rekap tanpa warna); baris galat tetap tampil dengan penanda
 * dan pesan, tanpa menghilangkan baris lain. Blok penanda tangan hanya ada di berkas (Q5C-08).
 */
import { UiBadge, UiStateMessage, UiTableSkeleton } from '@/shared/ui'

import { angkaId } from '../format'
import type { BarisRekapTukin, PenguranganRekap } from '../types.laporan.rekap'

/** CR-267: `adaHasil` false (belum ada respons / galat) → teks kosong tidak tampil. */
withDefaults(defineProps<{ items: BarisRekapTukin[]; memuat?: boolean; mulaiNomor?: number; adaHasil?: boolean }>(), { memuat: false, mulaiNomor: 1, adaHasil: true })

const KOLOM: (keyof PenguranganRekap)[] = ['TL', 'PSW', 'TK', 'TA', 'CUTI', 'TB']
// Offset kiri kolom sticky = jumlah lebar kolom sebelumnya (No 3rem, Nama 14rem).
const OFFSET_NAMA = { '--sticky-kiri': '3rem' }
const OFFSET_NIP = { '--sticky-kiri': '17rem' }

// CR-277: kepala tabel V5 (abu, 12 px, tidak tebal); `!bg` supaya sel kepala kolom sticky kiri ikut abu.
const TH = 'border-b border-v5-border-subtle !bg-slate-50 text-[0.75rem] font-normal leading-4 text-v5-text-muted'
</script>

<template>
  <!-- CR-277: tabel lebar V5 selebar kartu; skeleton dan keadaan kosong di luar tabel (UiStateMessage). -->
  <div v-if="memuat && items.length === 0" class="table-fill border-t border-v5-border-subtle" data-testid="tabel-rekap-memuat">
    <UiTableSkeleton :rows="6" :cols="16" />
  </div>
  <div v-else-if="adaHasil && items.length === 0" class="border-t border-v5-border-subtle p-5" data-testid="rekap-tukin-kosong">
    <UiStateMessage type="no-result" title="Tidak ada data untuk filter ini." compact />
  </div>
  <div v-else class="table-fill scrollbar-slim overflow-x-auto border-t border-v5-border-subtle" data-testid="tabel-rekap-tukin">
    <table class="w-full min-w-[88rem] border-collapse text-left text-[0.875rem] leading-5">
      <thead>
        <tr>
          <th scope="col" rowspan="2" :class="TH" class="col-sticky-kiri w-12 min-w-[3rem] px-3 py-2.5 text-center">No</th>
          <th scope="col" rowspan="2" :class="TH" class="col-sticky-kiri w-56 min-w-[14rem] px-3 py-2.5" :style="OFFSET_NAMA">Nama</th>
          <th scope="col" rowspan="2" :class="TH" class="col-sticky-kiri w-44 min-w-[11rem] px-3 py-2.5" :style="OFFSET_NIP">NIP</th>
          <th scope="col" rowspan="2" :class="TH" class="min-w-[16rem] px-3 py-2.5">Unit Es. I</th>
          <th scope="col" rowspan="2" :class="TH" class="min-w-[16rem] px-3 py-2.5">Unit Es. II</th>
          <th scope="colgroup" colspan="6" :class="TH" class="h-10 px-3 py-2 text-center">Jumlah Pengurangan (%)</th>
          <th scope="col" rowspan="2" :class="TH" class="px-3 py-2.5 text-right">Total Pengurangan Presensi (%)</th>
          <th scope="col" rowspan="2" :class="TH" class="px-3 py-2.5 text-right">Total Pengurangan SKP (%)</th>
          <th scope="col" rowspan="2" :class="TH" class="px-3 py-2.5 text-right">Total Potongan (%)</th>
          <th scope="col" rowspan="2" :class="TH" class="min-w-[16rem] px-3 py-2.5">Keterangan</th>
        </tr>
        <tr>
          <th v-for="k in KOLOM" :key="k" scope="col" :class="TH" class="top-10 px-3 py-2 text-right">{{ k }}</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-v5-border-subtle">
        <tr v-for="(row, i) in items" :key="row.nip" class="align-top" :data-testid="`rekap-row-${row.nip}`" :data-galat="row.galat ? row.galat.code : undefined">
          <td class="col-sticky-kiri px-3 py-3 text-center tabular-nums text-v5-text-secondary">{{ mulaiNomor + i }}</td>
          <td class="col-sticky-kiri px-3 py-3 font-medium text-v5-text" :style="OFFSET_NAMA">{{ row.nama }}</td>
          <td class="col-sticky-kiri px-3 py-3 tabular-nums text-v5-text-secondary" :style="OFFSET_NIP">{{ row.nip }}</td>
          <td class="px-3 py-3 text-v5-text-secondary">{{ row.unit_es1 || '-' }}</td>
          <td class="px-3 py-3 text-v5-text-secondary">{{ row.unit_es2 || '-' }}</td>
          <td v-for="k in KOLOM" :key="k" class="px-3 py-3 text-right tabular-nums text-v5-text-secondary" :data-kolom="k">{{ row.pengurangan ? angkaId(row.pengurangan[k]) : '—' }}</td>
          <td class="px-3 py-3 text-right tabular-nums text-v5-text-secondary" data-kolom="total_presensi">{{ row.galat ? '—' : angkaId(row.total_presensi) }}</td>
          <td class="px-3 py-3 text-right tabular-nums text-v5-text-secondary" data-kolom="total_skp">{{ row.galat ? '—' : angkaId(row.total_skp) }}</td>
          <td class="px-3 py-3 text-right font-semibold tabular-nums text-v5-text" data-kolom="total_potongan">{{ row.galat ? '—' : angkaId(row.total_potongan) }}</td>
          <td class="px-3 py-3 text-v5-text-secondary">
            <div v-if="row.galat" class="flex flex-col items-start gap-1" :data-testid="`rekap-galat-${row.nip}`">
              <UiBadge tone="danger">Galat</UiBadge>
              <span>{{ row.galat.message }}</span>
            </div>
            <span v-else class="whitespace-pre-line">{{ row.keterangan || '-' }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
