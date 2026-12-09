<script setup lang="ts">
/**
 * Panel hasil kalkulator cuti (PRD §6.11.3): lama cuti, tanggal akhir (jenis Besar), hari libur dalam rentang, dan
 * kuota jenis Tahunan. SEMUA angka dari `POST cuti/hitung-lama`; komponen hanya menampilkan. Tidak mengunci tombol Simpan.
 *
 * CR-248 (V5 Fase 4, Figma Panel Kalkulator `2659:78180`/`78192`/`78228`, a17-4): kartu V5 (radius 18, padding 20, garis
 * halus); tiap angka satu baris label kiri – nilai kanan; pembatas antarbagian; "Sisa Setelah Pengajuan" merah bila
 * negatif. Tanpa judul terlihat (putusan Horii 10-12, U-1) — nama panel hanya lewat label aksesibel pemanggil
 * (`UiFormDialog sampingLabel`). Kuota tidak cukup = `UiNotice` V5 nada danger berjudul "Saldo cuti tidak cukup" (putusan
 * D-6 b19-9); ISI pesan tetap dari server. Label, angka, dan `data-testid` tidak berubah.
 *
 * Pengumuman pembaca layar: angka hasil berada di wilayah `aria-live="polite"`; alert saldo (`role="alert"`) sengaja di
 * LUAR wilayah itu supaya tidak diumumkan dua kali.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'

import { UiNotice } from '@/shared/ui'

import type { HitungLamaCuti } from '../types'

defineProps<{ hasil: HitungLamaCuti | null; memuat: boolean; galatUmum: string; tampilkanTglAkhir: boolean }>()

const BARIS = 'flex items-baseline justify-between gap-4'
const DT = 'text-v5-text-secondary'
const DD = 'text-right tabular-nums text-v5-text'
</script>

<template>
  <div class="space-y-4 rounded-v5-lg border border-v5-border-subtle bg-white p-5 text-[0.8125rem] leading-5" data-testid="kalkulator-cuti">
    <div class="space-y-4" aria-live="polite" data-testid="kalkulator-hasil">
    <p v-if="memuat && !hasil" class="text-v5-text-muted" data-testid="kalkulator-memuat">Menghitung…</p>
    <p v-else-if="!hasil && !galatUmum" class="text-v5-text-muted" data-testid="kalkulator-kosong">
      Pilih jenis cuti dan tanggal untuk melihat lama cuti dan sisa kuota.
    </p>
    <UiNotice v-if="galatUmum" appearance="v5" tone="warning" data-testid="kalkulator-galat">{{ galatUmum }}</UiNotice>

    <template v-if="hasil">
      <dl class="space-y-2">
        <div :class="BARIS">
          <dt :class="DT">Lama Cuti</dt>
          <dd :class="[DD, 'font-medium']" data-testid="kalkulator-lama">{{ hasil.lama_cuti }} {{ hasil.satuan_lama_cuti }}</dd>
        </div>
        <div v-if="tampilkanTglAkhir && hasil.tgl_akhir" :class="BARIS">
          <dt :class="DT">Tanggal Akhir</dt>
          <dd :class="[DD, 'font-medium']" data-testid="kalkulator-tgl-akhir">{{ tgl(hasil.tgl_akhir) }}</dd>
        </div>
      </dl>

      <div v-if="hasil.hari_libur.length" class="border-t border-v5-border-subtle pt-4" data-testid="kalkulator-libur">
        <p :class="DT">Hari libur dalam rentang</p>
        <ul class="mt-1 list-inside list-disc text-v5-text">
          <li v-for="h in hasil.hari_libur" :key="h.tanggal">{{ tgl(h.tanggal) }} — {{ h.keterangan }}</li>
        </ul>
      </div>

      <div v-if="hasil.kuota" class="border-t border-v5-border-subtle pt-4" data-testid="kalkulator-kuota">
        <p class="mb-2 font-medium text-v5-text">Sisa Kuota Cuti Tahunan {{ hasil.kuota.tahun }}</p>
        <dl class="space-y-2">
          <div :class="BARIS"><dt :class="DT">N</dt><dd :class="DD">{{ hasil.kuota.sisa_cuti }}</dd></div>
          <div :class="BARIS"><dt :class="DT">N-1</dt><dd :class="DD">{{ hasil.kuota.sisa_cuti_n1 }}</dd></div>
          <div :class="BARIS"><dt :class="DT">N-2</dt><dd :class="DD">{{ hasil.kuota.sisa_cuti_n2 }}</dd></div>
          <div :class="BARIS"><dt :class="DT">Total Saldo</dt><dd :class="DD" data-testid="kalkulator-saldo">{{ hasil.kuota.saldo_tahun_ini }}</dd></div>
          <div :class="BARIS"><dt :class="DT">Dalam Proses</dt><dd :class="DD">{{ hasil.kuota.menunggu_tahun_ini }}</dd></div>
          <div :class="BARIS"><dt :class="DT">Diajukan Sekarang</dt><dd :class="DD">{{ hasil.kuota.diajukan_tahun_ini }}</dd></div>
          <div :class="[BARIS, 'border-t border-v5-border-subtle pt-3']">
            <dt :class="DT">Sisa Setelah Pengajuan</dt>
            <dd
              class="text-right font-semibold tabular-nums"
              :class="hasil.kuota.sisa_setelah_tahun_ini < 0 ? 'text-v5-error-strong' : 'text-v5-text'"
              data-testid="kalkulator-sisa-setelah"
            >
              {{ hasil.kuota.sisa_setelah_tahun_ini }}
            </dd>
          </div>
        </dl>

        <div v-if="hasil.kuota.diajukan_tahun_depan > 0" class="mt-4 border-t border-v5-border-subtle pt-4" data-testid="kalkulator-tahun-depan">
          <p class="mb-2 font-medium text-v5-text">Porsi Tahun {{ hasil.kuota.tahun + 1 }} (pengajuan lintas tahun)</p>
          <dl class="space-y-2">
            <div :class="BARIS"><dt :class="DT">Saldo</dt><dd :class="DD">{{ hasil.kuota.saldo_tahun_depan }}</dd></div>
            <div :class="BARIS"><dt :class="DT">Dalam Proses</dt><dd :class="DD">{{ hasil.kuota.menunggu_tahun_depan }}</dd></div>
            <div :class="BARIS"><dt :class="DT">Diajukan</dt><dd :class="DD">{{ hasil.kuota.diajukan_tahun_depan }}</dd></div>
            <div :class="[BARIS, 'border-t border-v5-border-subtle pt-3']">
              <dt :class="DT">Sisa Setelah Pengajuan</dt>
              <dd
                class="text-right font-semibold tabular-nums"
                :class="hasil.kuota.sisa_setelah_tahun_depan < 0 ? 'text-v5-error-strong' : 'text-v5-text'"
                data-testid="kalkulator-sisa-setelah-depan"
              >
                {{ hasil.kuota.sisa_setelah_tahun_depan }}
              </dd>
            </div>
          </dl>
        </div>

        <p v-if="hasil.kuota.cukup && hasil.kuota.pesan" class="mt-3 text-v5-text-secondary" data-testid="kalkulator-pesan">{{ hasil.kuota.pesan }}</p>
      </div>
    </template>
    </div>

    <UiNotice v-if="hasil?.kuota && !hasil.kuota.cukup" appearance="v5" tone="danger" title="Saldo cuti tidak cukup" data-testid="kalkulator-tidak-cukup">
      {{ hasil.kuota.pesan || 'Kuota cuti tidak mencukupi.' }}
    </UiNotice>
  </div>
</template>
