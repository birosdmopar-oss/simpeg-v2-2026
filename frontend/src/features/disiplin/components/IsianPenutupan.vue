<script setup lang="ts">
/**
 * Isian Tahap 9 · Penutupan (PRD §7.7/§7.8, prototipe v31 `fieldsHtml` t=9): tabel pencocokan otomatis (jenis hukuman ↔ riwayat
 * SIMPEG ↔ realisasi keuangan; pemblokiran; dokumen) + daftar periksa rekonsiliasi `cek_wajib` dari server (jalur berhukuman 4
 * butir; jalur pemulihan dokumen + pemulihan nama baik, + pengembalian potongan sesudah koreksi batal — label `cek_label`,
 * keputusan 14). Status Dicabut/Dibatalkan dari putusan upaya atau koreksi tampil di atas tabel (review MAKE-508).
 */
import { computed, ref, watch } from 'vue'

import { UiBadge, UiCheckbox, UiNotice, UiTextarea } from '@/shared/ui'

import { LABEL_CEK_PENUTUPAN, LABEL_PUTUSAN, URUTAN_CEK_PENUTUPAN } from '../constants'
import { formatBulan, formatRupiah, formatTanggal, labelJenisUpaya } from '../kasus'
import type { CekPenutupan, Kasus, Keputusan, Penutupan, Upaya } from '../types'

const props = defineProps<{
  kasus: Kasus
  penutupan: Penutupan
  keputusan: Keputusan | null
  upaya: Upaya | null
  galat: Record<string, string>
  menyimpan: boolean
}>()

const emit = defineEmits<{ simpan: [patch: Record<string, unknown>] }>()

const p = computed(() => props.penutupan)
const cocok = computed(() => p.value.pencocokan)
const butir = computed(() => URUTAN_CEK_PENUTUPAN.filter((k) => p.value.cek_wajib.includes(k)))
const label = (k: CekPenutupan) => p.value.cek_label?.[k] ?? LABEL_CEK_PENUTUPAN[k]

/** Status Dicabut/Dibatalkan: putusan upaya Mencabut/Membatalkan, atau koreksi FD-21 `batal` (`kasus.dibatalkan`). */
const pembatalan = computed(() => {
  const put = props.upaya?.putusan
  if (put === 'mencabut' || put === 'membatalkan') {
    return `Keputusan ${put === 'mencabut' ? 'dicabut' : 'dibatalkan'} melalui ${labelJenisUpaya(props.upaya?.jenis).toLowerCase()} (putusan ${LABEL_PUTUSAN[put]}${props.upaya?.nomor_putusan ? ` · ${props.upaya.nomor_putusan}` : ''}).`
  }
  if (props.kasus.dibatalkan) return 'Keputusan dibatalkan melalui koreksi/pemulihan.'
  return null
})

const keputusanTeks = computed(() => {
  if (props.kasus.dibatalkan || pembatalan.value) return 'Dibatalkan'
  if (p.value.jalur_pemulihan) return 'Tidak terbukti'
  return cocok.value.jenis_hukuman ?? '—'
})
const riwayatAktif = computed(() => cocok.value.riwayat !== null && cocok.value.riwayat.status === 1)
const riwayatTeks = computed(() => {
  const r = cocok.value.riwayat
  if (!r) return p.value.jalur_pemulihan ? 'Tidak ada riwayat' : 'Belum ada riwayat'
  return `${r.jenis_hukdis ?? '—'} · ${r.no_sk ?? '—'}${r.status === 1 ? '' : ' (dihapus)'}`
})
const jenisCocok = computed(() => (p.value.jalur_pemulihan ? !riwayatAktif.value : riwayatAktif.value))
const blokirTerbuka = computed(() => cocok.value.blokir.filter((b) => b.dibuka_pada === null))
const blokirCocok = computed(() => !p.value.jalur_pemulihan || blokirTerbuka.value.length === 0)
/** CR-411 (K-58 butir H): realisasi keuangan berselisih periode (terlambat / sebelum bulan efektif) → "Periksa". */
const realisasi = computed(() => (cocok.value.berdampak_keuangan ? cocok.value.realisasi_keuangan : null))
const realisasiCocok = computed(() => !!realisasi.value && !realisasi.value.selisih)
const realisasiKeterangan = computed(() => {
  const r = realisasi.value
  if (!r) return cocok.value.berdampak_keuangan ? 'Belum ada realisasi' : '—'
  if (!r.selisih) return `Sesuai periode seharusnya${r.seharusnya ? ` (${formatBulan(r.seharusnya)})` : ''}`
  const sebab = r.sebelum_efektif ? 'Lebih awal dari bulan tanggal efektif' : `Terlambat dari periode seharusnya${r.seharusnya ? ` (${formatBulan(r.seharusnya)})` : ''}`
  return r.alasan_selisih ? `${sebab} · alasan: ${r.alasan_selisih}` : sebab
})
const realisasiTeks = computed(() => {
  if (!cocok.value.berdampak_keuangan) return '—'
  const r = cocok.value.realisasi_keuangan
  return r ? `${formatBulan(r.periode)} · Rp ${formatRupiah(r.nilai_potongan)}` : 'Belum ada realisasi'
})

const catatan = ref('')
watch(
  () => p.value.catatan,
  (v) => {
    catatan.value = v ?? ''
  },
  { immediate: true },
)
function simpanCatatan(): void {
  if (catatan.value.trim() === (p.value.catatan ?? '').trim()) return
  emit('simpan', { catatan: catatan.value.trim() === '' ? null : catatan.value.trim() })
}
</script>

<template>
  <fieldset class="flex flex-col gap-4" :aria-busy="menyimpan || undefined" data-testid="disiplin-isian-penutupan">
    <legend class="sr-only">Isian penutupan</legend>
    <UiNotice v-if="pembatalan" tone="warning" data-testid="disiplin-tutup-pembatalan">{{ pembatalan }}</UiNotice>
    <UiNotice v-else-if="p.jalur_pemulihan" tone="info" data-testid="disiplin-tutup-pemulihan">
      Jalur pemulihan: terlapor dinyatakan tidak terbukti; tidak ada riwayat hukuman disiplin dan pemblokiran.
    </UiNotice>

    <div class="overflow-x-auto rounded-lg border border-slate-200">
      <table class="w-full text-left text-sm" data-testid="disiplin-tutup-pencocokan">
        <caption class="sr-only">Pencocokan otomatis keputusan, data SIMPEG, dan realisasi keuangan</caption>
        <thead class="bg-slate-50 text-xs text-slate-500">
          <tr>
            <th scope="col" class="px-4 py-2 font-medium">Butir</th>
            <th scope="col" class="px-4 py-2 font-medium">Keputusan</th>
            <th scope="col" class="px-4 py-2 font-medium">Data SIMPEG</th>
            <th scope="col" class="px-4 py-2 font-medium">Realisasi keuangan</th>
            <th scope="col" class="px-4 py-2 font-medium">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr>
            <td class="px-4 py-2 font-medium text-slate-900">Jenis hukuman</td>
            <td class="px-4 py-2 text-slate-700">{{ keputusanTeks }}</td>
            <td class="px-4 py-2 text-slate-700">{{ riwayatTeks }}</td>
            <td class="px-4 py-2 text-slate-700">{{ realisasiTeks }}</td>
            <td class="px-4 py-2"><UiBadge :tone="jenisCocok ? 'success' : 'warning'">{{ jenisCocok ? 'Cocok' : 'Periksa' }}</UiBadge></td>
          </tr>
          <tr v-if="cocok.berdampak_keuangan" data-testid="disiplin-tutup-realisasi">
            <td class="px-4 py-2 font-medium text-slate-900">Realisasi keuangan</td>
            <td class="px-4 py-2 text-slate-700">{{ realisasi?.seharusnya ? `Mulai ${formatBulan(realisasi.seharusnya)}` : '—' }}</td>
            <td class="px-4 py-2 text-slate-500">—</td>
            <td class="px-4 py-2 text-slate-700">
              {{ realisasi?.periode ? `Mulai ${formatBulan(realisasi.periode)}` : '—' }}
              <span class="block text-xs text-slate-500" data-testid="disiplin-tutup-realisasi-ket">{{ realisasiKeterangan }}</span>
            </td>
            <td class="px-4 py-2"><UiBadge :tone="realisasiCocok ? 'success' : 'warning'">{{ realisasiCocok ? 'Cocok' : 'Periksa' }}</UiBadge></td>
          </tr>
          <tr>
            <td class="px-4 py-2 font-medium text-slate-900">Pemblokiran</td>
            <td class="px-4 py-2 text-slate-700">{{ cocok.blokir.length ? `${cocok.blokir.length} layanan` : 'Tidak ada' }}</td>
            <td class="px-4 py-2 text-slate-700">
              {{ cocok.blokir.length ? `${blokirTerbuka.length} masih diblokir · ${cocok.blokir.length - blokirTerbuka.length} sudah dibuka` : 'Tidak ada' }}
            </td>
            <td class="px-4 py-2 text-slate-500">—</td>
            <td class="px-4 py-2"><UiBadge :tone="blokirCocok ? 'success' : 'warning'">{{ blokirCocok ? 'Cocok' : 'Periksa' }}</UiBadge></td>
          </tr>
          <tr>
            <td class="px-4 py-2 font-medium text-slate-900">Dokumen</td>
            <td class="px-4 py-2 text-slate-700" colspan="2">{{ cocok.jumlah_dokumen }} versi dokumen tersimpan</td>
            <td class="px-4 py-2 text-slate-500">—</td>
            <td class="px-4 py-2"><UiBadge tone="neutral">Lihat tab Dokumen</UiBadge></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="cocok.nomor_keputusan" class="text-xs text-slate-500">Nomor keputusan: {{ cocok.nomor_keputusan }}</p>

    <div class="flex flex-col gap-2" role="group" aria-labelledby="disiplin-tutup-cek-judul" data-testid="disiplin-tutup-cek">
      <p id="disiplin-tutup-cek-judul" class="text-sm font-medium text-slate-900">Daftar periksa rekonsiliasi</p>
      <div v-for="k in butir" :key="k" :data-testid="`disiplin-tutup-${k}`">
        <UiCheckbox
          :model-value="p[k]"
          :label="label(k)"
          :disabled="menyimpan"
          :invalid="!!galat[k]"
          @update:model-value="emit('simpan', { [k]: $event ? 1 : 0 })"
        />
      </div>
    </div>
    <UiTextarea v-model="catatan" label="Catatan penutupan (opsional)" :max-chars="500" :rows="2" :error="galat.catatan" testid="disiplin-tutup-catatan" @blur="simpanCatatan" />
    <p class="text-xs text-slate-500">Nomor arsip dibuat otomatis saat kasus ditutup. {{ p.ditutup_pada ? `Ditutup ${formatTanggal(p.ditutup_pada)}.` : '' }}</p>
  </fieldset>
</template>
