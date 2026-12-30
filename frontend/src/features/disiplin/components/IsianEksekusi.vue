<script setup lang="ts">
/**
 * Isian Tahap 7 · Eksekusi SDM dan Tahap 8 · Eksekusi Keuangan (PRD §7.7/§7.8, prototipe v31 `fieldsHtml` t=7/t=8).
 * - Tahap 7: tabel dampak (hanya kondisi sesudah hukuman) dari `isian.eksekusi.dampak` + butir otomatis; tanpa isian. Galat
 *   K-28 (jenis hukuman belum dipetakan) dari `kelengkapan.galat.id_jenis_hukdis`.
 * - Tahap 8: periode seharusnya (dihitung server dari P09), periode realisasi `UiMonthPicker`, nilai potongan/penyesuaian, dan
 *   alasan selisih periode (`alasan_terlambat`) bila realisasi sesudah periode seharusnya ATAU sebelum bulan tanggal efektif.
 *   CR-411 (K-58 butir H): periode sebelum bulan efektif dicatat apa adanya dengan peringatan (bukan ditolak seperti CR-270).
 */
import { CircleCheck } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'

import { UiBadge, UiNotice, UiTextField } from '@/shared/ui'

import { PESAN_REALISASI_SEBELUM_EFEKTIF } from '../constants'
import { formatBulan, formatRupiah, formatTanggal, nilaiPotongan, tambahBulan } from '../kasus'
import type { Eksekusi, Kasus, Keputusan, Penyampaian } from '../types'

const props = defineProps<{
  kasus: Kasus
  eksekusi: Eksekusi | null
  penyampaian: Penyampaian | null
  keputusan: Keputusan | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const hk = computed(() => props.keputusan?.hukuman ?? null)
const blokir = computed(() => (props.eksekusi?.dampak ?? []).filter((d) => d.layanan !== 'riwayat_disiplin' && d.terdampak))

// ------------------------------------------------------------------ Tahap 8
const bulanEfektif = computed(() => (props.penyampaian?.tgl_efektif ?? '').slice(0, 7))
const seharusnya = computed(() => props.eksekusi?.periode_seharusnya ?? null)
const masa = computed(() => hk.value?.masa_bulan ?? 0)
const rentangSeharusnya = computed(() => {
  if (!seharusnya.value) return '—'
  return masa.value > 0 ? `${formatBulan(seharusnya.value)} – ${formatBulan(tambahBulan(seharusnya.value, masa.value - 1))}` : formatBulan(seharusnya.value)
})
const realisasi = computed(() => props.eksekusi?.periode_realisasi ?? null)
const terlambat = computed(() => !!realisasi.value && !!seharusnya.value && realisasi.value > seharusnya.value)
const sebelumEfektif = computed(() => !!realisasi.value && !!bulanEfektif.value && realisasi.value < bulanEfektif.value)
const tepat = computed(() => !!realisasi.value && !!seharusnya.value && realisasi.value <= seharusnya.value && realisasi.value >= bulanEfektif.value)

const galatLokal = ref<Record<string, string>>({})
const tanpaKunci = (o: Record<string, string>, k: string) => Object.fromEntries(Object.entries(o).filter(([x]) => x !== k))
const galatKolom = (k: string) => galatLokal.value[k] ?? props.galat[k]

function pilihRealisasi(v: string): void {
  galatLokal.value = tanpaKunci(galatLokal.value, 'periode_realisasi')
  emit('simpan', { periode_realisasi: v === '' ? null : v })
}

const nilai = ref('')
const alasan = ref('')
watch(
  () => [props.eksekusi?.nilai_potongan, props.eksekusi?.alasan_terlambat],
  () => {
    nilai.value = props.eksekusi?.nilai_potongan ? formatRupiah(props.eksekusi.nilai_potongan) : ''
    alasan.value = props.eksekusi?.alasan_terlambat ?? ''
  },
  { immediate: true },
)
function simpanNilai(): void {
  const teks = nilai.value.trim()
  if (teks === '') {
    if (props.eksekusi?.nilai_potongan !== null) emit('simpan', { nilai_potongan: null })
    return
  }
  const angka = nilaiPotongan(teks)
  if (angka === null) {
    galatLokal.value = { ...galatLokal.value, nilai_potongan: 'Nilai potongan/penyesuaian berupa angka (contoh 1.250.000).' }
    return
  }
  galatLokal.value = tanpaKunci(galatLokal.value, 'nilai_potongan')
  if (Number(angka) !== Number(props.eksekusi?.nilai_potongan ?? NaN)) emit('simpan', { nilai_potongan: angka })
}
function simpanAlasan(): void {
  if (alasan.value.trim() === (props.eksekusi?.alasan_terlambat ?? '').trim()) return
  emit('simpan', { alasan_terlambat: alasan.value.trim() === '' ? null : alasan.value.trim() })
}
const st = (k: string) => (galatKolom(k) ? 'error' : 'default')
</script>

<template>
  <!-- Tahap 7 -->
  <div v-if="kasus.tahap === 7" class="flex flex-col gap-4" data-testid="disiplin-isian-sdm">
    <UiNotice v-if="galat.id_jenis_hukdis" tone="danger" data-testid="disiplin-sdm-k28">{{ galat.id_jenis_hukdis }}</UiNotice>
    <div class="overflow-x-auto rounded-lg border border-slate-200">
      <table class="w-full text-left text-sm" data-testid="disiplin-sdm-dampak">
        <caption class="sr-only">Dampak setelah dijatuhi hukuman</caption>
        <thead class="bg-slate-50 text-xs text-slate-500">
          <tr>
            <th scope="col" class="px-4 py-2 font-medium">Data</th>
            <th scope="col" class="px-4 py-2 font-medium">Setelah dijatuhi hukuman</th>
            <th scope="col" class="px-4 py-2 font-medium">Cara</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr>
            <td class="px-4 py-2 font-medium text-slate-900">Riwayat disiplin</td>
            <td class="px-4 py-2 text-slate-700">{{ hk?.nama ?? '—' }} · {{ keputusan?.nomor ?? '—' }}</td>
            <td class="px-4 py-2"><UiBadge tone="success">{{ eksekusi?.riwayat_ditulis_pada ? 'Sudah ditulis' : 'Otomatis saat tahap selesai' }}</UiBadge></td>
          </tr>
          <tr v-for="d in blokir" :key="d.layanan">
            <td class="px-4 py-2 font-medium text-slate-900">{{ d.label }}</td>
            <td class="px-4 py-2 text-slate-700">Diblokir s.d. {{ formatTanggal(d.sampai) }}</td>
            <td class="px-4 py-2"><UiBadge tone="success">Otomatis saat efektif</UiBadge></td>
          </tr>
          <tr v-if="blokir.length === 0">
            <td class="px-4 py-2 font-medium text-slate-900">Pemblokiran layanan</td>
            <td class="px-4 py-2 text-slate-700">Tidak ada</td>
            <td class="px-4 py-2 text-slate-500">—</td>
          </tr>
        </tbody>
      </table>
    </div>
    <ul class="flex flex-col gap-2 text-sm text-slate-700" data-testid="disiplin-sdm-otomatis">
      <li class="flex gap-2">
        <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
        Riwayat hukuman disiplin dicatat otomatis ke SIMPEG (riwayat hukdis) dari data keputusan saat tahap ini diselesaikan; koreksi riwayat
        tetap lewat menu Hukuman Disiplin oleh Super Admin.
      </li>
      <li class="flex gap-2">
        <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
        Pemblokiran sesuai tabel jenis hukuman.
      </li>
      <li v-if="blokir.length > 0" class="flex gap-2">
        <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
        Notifikasi pemblokiran terkirim ke terlapor: dasar, tanggal mulai, jangka waktu, dan mekanisme koreksi (SK Sesmen 116/2026 Lampiran
        huruf E angka 2 huruf f).
      </li>
    </ul>
  </div>

  <!-- Tahap 8 -->
  <fieldset v-else class="flex flex-col gap-4" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-keuangan">
    <legend class="sr-only">Isian eksekusi keuangan</legend>
    <dl class="grid gap-x-6 gap-y-2 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2" data-testid="disiplin-keu-ringkas">
      <div>
        <dt class="text-slate-500">Jenis dampak</dt>
        <dd class="text-slate-900">{{ keputusan?.dampak_keuangan ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-slate-500">Periode seharusnya</dt>
        <dd class="text-slate-900" data-testid="disiplin-keu-seharusnya">{{ rentangSeharusnya }}</dd>
      </div>
      <div>
        <dt class="text-slate-500">Dasar</dt>
        <dd class="text-slate-900">{{ keputusan?.nomor ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-slate-500">Efektif</dt>
        <dd class="text-slate-900">{{ formatTanggal(penyampaian?.tgl_efektif) }}</dd>
      </div>
    </dl>
    <UiNotice tone="info" :title="`Periode pertama seharusnya: ${formatBulan(seharusnya)}`" data-testid="disiplin-keu-catatan-periode">
      Dihitung otomatis dari tanggal efektif {{ formatTanggal(penyampaian?.tgl_efektif) }} dan tanggal tutup administrasi tunjangan kinerja
      (parameter P09): efektif sesudah tanggal tutup mulai bulan berikutnya. Keputusan dilaksanakan sejak tanggal mulai berlaku (SK Sesmen
      116/2026 Lampiran huruf E angka 1 huruf e).
    </UiNotice>
    <div class="grid gap-4 sm:grid-cols-2">
      <UiTextField
        :model-value="realisasi ?? ''"
        type="month"
        label="Periode realisasi pertama"
        required
        :state="st('periode_realisasi')"
        :help-text="galatKolom('periode_realisasi') ?? 'Sesuai bukti realisasi (D8.2) dari Biro Keuangan'"
        data-testid="disiplin-keu-periode"
        @update:model-value="pilihRealisasi"
      />
      <UiTextField
        v-model="nilai"
        label="Nilai potongan/penyesuaian per periode (Rp)"
        inputmode="numeric"
        placeholder="Contoh: 1.250.000"
        required
        :state="st('nilai_potongan')"
        :help-text="galatKolom('nilai_potongan') ?? 'Diisi manual sesuai bukti realisasi D8.2 dari Biro Keuangan'"
        data-testid="disiplin-keu-nilai"
        @blur="simpanNilai"
      />
    </div>
    <template v-if="terlambat || sebelumEfektif">
      <UiNotice v-if="terlambat" tone="warning" data-testid="disiplin-keu-terlambat">
        Terlambat dari periode seharusnya ({{ formatBulan(seharusnya) }}). Wajib isi alasan; keterlambatan dihitung di indikator ketepatan
        eksekusi keuangan.
      </UiNotice>
      <UiNotice v-else tone="warning" data-testid="disiplin-keu-sebelum-efektif">{{ PESAN_REALISASI_SEBELUM_EFEKTIF }}</UiNotice>
      <UiTextField
        v-model="alasan"
        label="Alasan selisih periode"
        :max-chars="500"
        :placeholder="terlambat ? 'Contoh: keputusan diterima Biro Keuangan setelah tanggal tutup' : 'Contoh: periode sesuai bukti realisasi D8.2'"
        required
        :state="st('alasan_terlambat')"
        :help-text="galatKolom('alasan_terlambat') ?? 'Dicatat untuk rekonsiliasi Tahap 9 (status Periksa).'"
        data-testid="disiplin-keu-alasan"
        @blur="simpanAlasan"
      />
    </template>
    <ul class="flex flex-col gap-2 text-sm text-slate-700">
      <li v-if="tepat" class="flex gap-2" data-testid="disiplin-keu-tepat">
        <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
        Potongan dimulai tepat pada periode seharusnya.
      </li>
      <li class="flex gap-2">
        <CircleCheck class="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden="true" />
        Tidak ada potongan ganda pada periode yang sama.
      </li>
    </ul>
  </fieldset>
</template>
