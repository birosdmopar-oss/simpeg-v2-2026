<script setup lang="ts">
/**
 * Tampilan Biro Keuangan di Detail Kasus (PRD §7.8 AC-D08.4, prototipe v31 `vDetail` role keuangan; BPD-2): kartu keputusan,
 * dokumen keuangan D5.1/D8.1/D8.2 (unduh, AC-D07.14), catatan "tidak tersedia untuk peran Anda", tanpa tab Pihak/Riwayat.
 * DTO K: `kasus` terbatas `{id, nomor, tahap, keadaan, mode, terlapor, nomor_arsip, dibatalkan}` + `keputusan` (CR-270: nomor/tanggal,
 * jenis hukuman dengan persen tunkin dan masa, dampak keuangan, tanggal efektif/akhir, periode potongan seharusnya/realisasi) +
 * dokumen keuangan. Nomor/tanggal keputusan memakai `keputusan` (cadangan: metadata D5.1).
 */
import { Download, Lock } from 'lucide-vue-next'
import { computed } from 'vue'

import { UiBadge, UiCard, UiIconButton, UiNotice } from '@/shared/ui'

import { useUnduhDokumen } from '../composables/useUnduhDokumen'
import { LABEL_KEADAAN, NAMA_TAHAP } from '../constants'
import { formatBulan, formatTanggal } from '../kasus'
import type { DetailKasus } from '../types'

const props = defineProps<{ detail: DetailKasus }>()

const KODE_KEUANGAN = [
  { kode: 'D5.1', nama: 'Keputusan pejabat yang berwenang' },
  { kode: 'D8.1', nama: 'Nota penerusan ke Biro Keuangan' },
  { kode: 'D8.2', nama: 'Bukti realisasi potongan' },
]

const kasus = computed(() => props.detail.kasus)
const dokumen = computed(() =>
  KODE_KEUANGAN.map((k) => {
    const ada = props.detail.dokumen.find((d) => d.kode === k.kode)
    return { kode: k.kode, nama: ada?.nama ?? k.nama, aktif: ada?.aktif ?? null }
  }),
)
const sk = computed(() => dokumen.value[0]?.aktif ?? null)
const kp = computed(() => props.detail.keputusan ?? null)
const nomorKeputusan = computed(() => kp.value?.nomor ?? sk.value?.nomor ?? null)
const tanggalKeputusan = computed(() => kp.value?.tanggal ?? sk.value?.tanggal ?? null)
/** "Penurunan … · potongan tunkin 25% · 12 bulan" (tanpa bagian yang kosong). */
const jenisHukuman = computed(() => {
  const h = kp.value?.hukuman
  if (!h?.nama) return '—'
  const bagian = [h.nama]
  if (h.persen_tunkin) bagian.push(`potongan tunkin ${h.persen_tunkin}%`)
  if (h.masa_bulan) bagian.push(`${h.masa_bulan} bulan`)
  return bagian.join(' · ')
})
const { mengunduh, unduh } = useUnduhDokumen(() => props.detail.kasus.id)
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]" data-testid="disiplin-tampilan-keuangan">
    <div class="flex flex-col gap-4">
      <UiCard title="Keputusan">
        <div class="mb-3 flex flex-wrap items-center gap-2">
          <UiBadge tone="neutral">Hanya baca</UiBadge>
          <UiBadge :tone="kasus.keadaan === 'selesai' ? 'success' : 'info'">{{ LABEL_KEADAAN[kasus.keadaan] }}</UiBadge>
          <UiBadge v-if="kasus.dibatalkan" tone="warning">Dibatalkan</UiBadge>
        </div>
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2" data-testid="disiplin-keu-keputusan">
          <div>
            <dt class="text-xs text-slate-500">Terlapor</dt>
            <dd class="text-slate-900">{{ kasus.terlapor.nama }}</dd>
            <dd class="text-xs text-slate-500">{{ kasus.terlapor.unit ?? '—' }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Tahap</dt>
            <dd class="text-slate-900">{{ kasus.tahap }} · {{ NAMA_TAHAP[kasus.tahap] }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Jenis hukuman</dt>
            <dd class="text-slate-900" data-testid="disiplin-keu-jenis">{{ jenisHukuman }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Tanggal efektif</dt>
            <dd class="text-slate-900" data-testid="disiplin-keu-efektif">
              {{ formatTanggal(kp?.tgl_efektif) }}<template v-if="kp?.tgl_akhir"> s.d. {{ formatTanggal(kp.tgl_akhir) }}</template>
            </dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Nomor keputusan</dt>
            <dd class="text-slate-900">{{ nomorKeputusan ?? '—' }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Tanggal keputusan</dt>
            <dd class="text-slate-900">{{ formatTanggal(tanggalKeputusan) }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Periode potongan/penyesuaian seharusnya</dt>
            <dd class="text-slate-900" data-testid="disiplin-keu-periode-seharusnya">{{ formatBulan(kp?.periode_potongan.seharusnya) }}</dd>
          </div>
          <div>
            <dt class="text-xs text-slate-500">Periode potongan/penyesuaian realisasi</dt>
            <dd class="text-slate-900" data-testid="disiplin-keu-periode-realisasi">{{ formatBulan(kp?.periode_potongan.realisasi) }}</dd>
          </div>
          <div v-if="kp?.dampak_keuangan" class="sm:col-span-2">
            <dt class="text-xs text-slate-500">Dampak keuangan</dt>
            <dd class="text-slate-900" data-testid="disiplin-keu-dampak">{{ kp.dampak_keuangan }}</dd>
          </div>
          <div v-if="kasus.nomor_arsip">
            <dt class="text-xs text-slate-500">Nomor arsip</dt>
            <dd class="text-slate-900">{{ kasus.nomor_arsip }}</dd>
          </div>
        </dl>
      </UiCard>
      <UiCard title="Dokumen keuangan" flush>
        <ul class="divide-y divide-slate-100" data-testid="disiplin-keu-dokumen">
          <li v-for="d in dokumen" :key="d.kode" class="flex flex-wrap items-center gap-3 px-4 py-3" :data-testid="`disiplin-keu-dok-${d.kode}`">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium text-slate-900">{{ d.kode }} · {{ d.nama }}</p>
              <p class="text-xs text-slate-500">{{ d.aktif ? `No. ${d.aktif.nomor ?? '—'} · ${formatTanggal(d.aktif.tanggal)}` : 'Belum diunggah' }}</p>
            </div>
            <UiBadge :tone="d.aktif ? 'success' : 'neutral'">{{ d.aktif ? 'Lengkap' : 'Belum' }}</UiBadge>
            <UiIconButton
              v-if="d.aktif"
              :icon="Download"
              :label="`Unduh ${d.kode}`"
              :disabled="mengunduh !== null"
              disabled-reason="Sedang mengunduh"
              :testid="`disiplin-keu-unduh-${d.kode}`"
              @click="d.aktif && unduh(d.aktif)"
            />
          </li>
        </ul>
      </UiCard>
      <p class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600" data-testid="disiplin-keu-terkunci-pihak">
        <Lock class="size-4 shrink-0" aria-hidden="true" /> Identitas pelapor dan saksi — tidak tersedia untuk peran Anda
      </p>
      <p class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600" data-testid="disiplin-keu-terkunci-dok">
        <Lock class="size-4 shrink-0" aria-hidden="true" /> Dokumen verifikasi, pemeriksaan, dan analisis — tidak tersedia untuk peran Anda
      </p>
    </div>
    <aside class="flex flex-col gap-4">
      <UiNotice tone="info">Anda melihat data minimum untuk eksekusi dan audit keuangan, sesuai matriks hak akses.</UiNotice>
      <UiCard title="Tugas Biro Keuangan">
        <p class="text-sm text-slate-700">Jalankan potongan, penyesuaian, atau penghentian di aplikasi pembayaran mulai periode efektif, lalu serahkan bukti realisasi ke Biro SDMO (D8.2).</p>
      </UiCard>
    </aside>
  </div>
</template>
