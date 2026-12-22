<script setup lang="ts">
/**
 * Slip Gaji pegawai (D-11, PRD Fase 5A §7.8.1; role 2, 6, 7). Pilih periode dari `GET slip-gaji/saya` (tanpa nominal)
 * lalu empat keadaan legacy [K `list.php`]: tidak ada periode / data belum tersedia / tersedia belum dibuka (tombol
 * "Lihat Slip Gaji" → modal konfirmasi sekali buka) / sudah dibuka pada kunjungan berikutnya (waktu dibuka WIB, tanpa
 * nominal & tanpa Cetak PDF [K `cfa66c4`]). Rincian + "Cetak PDF" hanya pada sesi buka yang sama; nominal tidak disimpan
 * di storage browser. Gerbang rilis periode, status dibuka, dan isi slip seluruhnya dari server. Tata letak acuan PNG
 * Figma "UI Slip Gaji".
 */
// CR-280: ikon keadaan mengikuti Figma B-01 — kaca pembesar (belum tersedia), pindai (sudah dibuka), dokumen (tersedia).
import { FileText, Printer, ScanFace, Search } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiContentSkeleton, UiNotice, UiSelect, UiStateMessage, useToast } from '@/shared/ui'
import type { SelectOption } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'

import BukaSlipDialog from '../components/BukaSlipDialog.vue'
import SlipGajiKartu from '../components/SlipGajiKartu.vue'
import { slipGajiService } from '../services/slipGaji.service'
import type { PeriodeSlip, SlipTerbuka } from '../types'

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Presensi' }, { label: 'Slip Gaji' }]

const items = ref<PeriodeSlip[]>([])
const dipilih = ref<string>('')
const terbuka = ref<SlipTerbuka | null>(null)
const memuat = ref(true)
const failure = ref<string | null>(null)
const dialog = ref(false)
const membuka = ref(false)
const galatBuka = ref('')
const mencetak = ref(false)
// CR-363: galat percobaan sebelumnya tidak ikut tampil saat dialog dibuka lagi.
watch(dialog, (v) => {
  if (v) galatBuka.value = ''
})
// CR-285 (keputusan Horii 14-12): hasil aksi (Cetak PDF, 422 saat Buka slip) lewat toast; `failure` hanya untuk galat muat.
const toast = useToast()

const options = computed<SelectOption[]>(() => items.value.map((p) => ({ value: p.periode, label: p.label })))
const periode = computed(() => items.value.find((p) => p.periode === dipilih.value) ?? null)
const slip = computed(() => (terbuka.value && terbuka.value.periode === dipilih.value ? terbuka.value : null))

type Keadaan = 'memuat' | 'kosong' | 'belum-tersedia' | 'terbuka' | 'sudah-dibuka' | 'tersedia'
const keadaan = computed<Keadaan>(() => {
  if (memuat.value) return 'memuat'
  if (!periode.value) return 'kosong'
  if (slip.value) return 'terbuka'
  if (!periode.value.ada_data) return 'belum-tersedia'
  return periode.value.dibuka ? 'sudah-dibuka' : 'tersedia'
})

/** Pesan galat siap tampil: 404/422 memakai pesan server (mis. "Slip gaji periode … belum tersedia."), lainnya baku. */
function pesanGalat(error: unknown): string {
  if (isApiError(error) && (error.status === 404 || error.status === 422) && error.message) return error.message
  return describeApiError(error).message
}

async function muat(pilih?: string): Promise<void> {
  memuat.value = true
  failure.value = null
  try {
    const daftar = await slipGajiService.daftar()
    items.value = daftar.items
    const ada = (k: string | null | undefined): k is string => !!k && daftar.items.some((p) => p.periode === k)
    dipilih.value = ada(pilih) ? pilih : ada(daftar.periode_terbaru) ? daftar.periode_terbaru : (daftar.items[0]?.periode ?? '')
  } catch (error) {
    failure.value = pesanGalat(error)
  } finally {
    memuat.value = false
  }
}

async function buka(): Promise<void> {
  if (!periode.value) return
  membuka.value = true
  galatBuka.value = ''
  try {
    terbuka.value = await slipGajiService.buka(periode.value.periode)
    const p = periode.value
    p.dibuka = true
    p.viewed_at = terbuka.value.viewed_at
    p.viewed_at_wib = terbuka.value.viewed_at_wib
    dialog.value = false
  } catch (error) {
    if (isApiError(error) && error.status === 422) {
      // Mis. sudah dibuka di tab/perangkat lain atau periode belum dirilis: tutup modal, segarkan status dari server.
      // CR-285: modal sudah ditutup, jadi pesannya lewat toast (bukan `failure`, supaya keadaan halaman tidak diganti).
      dialog.value = false
      await muat(dipilih.value)
      toast.error(pesanGalat(error))
    } else {
      galatBuka.value = pesanGalat(error)
    }
  } finally {
    membuka.value = false
  }
}

async function cetak(): Promise<void> {
  if (!slip.value) return
  mencetak.value = true
  try {
    const berkas = await slipGajiService.pdf(slip.value.periode)
    simpanBerkas(berkas)
    toast.success(`Berkas ${berkas.nama} diunduh.`)
  } catch (error) {
    toast.error(pesanGalat(error))
  } finally {
    mencetak.value = false
  }
}

onMounted(() => muat())

// CR-274: gaya keadaan di tengah kartu (ikon bulat 56, judul, teks) mengikuti Figma B-01.
const TENGAH = 'flex flex-col items-center py-10 text-center'
const IKON = 'flex h-14 w-14 items-center justify-center rounded-full'
const JUDUL = 'mt-4 text-[1rem] font-semibold leading-6 text-v5-text'
const TEKS = 'mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary'
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-274: tampilan V5 (Figma Fase 5 B-01) — satu kartu kaca "Slip Gaji" (Cetak PDF di header saat slip terbuka),
         notice V5, pemilih Bulan, lalu keadaan di tengah. Gerbang buka, isi slip, dan API tidak berubah. -->
    <div data-testid="slip-gaji-page" :aria-busy="memuat || membuka">
      <h1 class="sr-only">Slip Gaji</h1>
      <UiCard glass title="Slip Gaji" data-testid="slip-panel">
        <template #actions>
          <UiButton v-if="keadaan === 'terbuka'" variant="secondary" appearance="v5" :loading="mencetak" data-testid="slip-cetak-pdf" @click="cetak">
            <Printer class="h-4 w-4" aria-hidden="true" /> Cetak PDF
          </UiButton>
        </template>

        <div class="space-y-4">
          <p class="text-[0.875rem] leading-5 text-v5-text-secondary">Lihat rincian penghasilan bersih Anda.</p>

          <UiNotice appearance="v5" tone="info" title="Informasi Slip Gaji.">
            Data pada slip gaji berasal dari Biro Perencanaan Keuangan. Jika terdapat ketidaksesuaian data gaji, silahkan hubungi Biro Perencanaan Keuangan.
          </UiNotice>
          <UiNotice appearance="v5" tone="warning" title="Perhatian.">Slip gaji hanya bisa diakses 1x per bulan dan dapat diunduh dalam format PDF.</UiNotice>
          <UiNotice v-if="failure" appearance="v5" tone="danger" data-testid="slip-failure">{{ failure }}</UiNotice>

          <div v-if="options.length" class="w-full sm:max-w-xs" data-testid="slip-periode">
            <UiSelect v-model="dipilih" label="Bulan" :options="options" :disabled="membuka" />
          </div>

          <UiContentSkeleton v-if="keadaan === 'memuat'" varian="detail" class="py-10" />

          <div v-else-if="keadaan === 'kosong' && !failure" class="py-6" data-testid="slip-kosong">
            <UiStateMessage type="no-data" title="Tidak ada periode slip gaji yang tersedia saat ini." compact />
          </div>

          <div v-else-if="keadaan === 'belum-tersedia'" :class="TENGAH" data-testid="slip-belum-tersedia">
            <span :class="[IKON, 'bg-warning-soft text-warning-strong']"><Search class="h-6 w-6" aria-hidden="true" /></span>
            <h2 :class="JUDUL">Data Belum Tersedia</h2>
            <p :class="[TEKS, 'max-w-sm']">
              Data slip gaji untuk periode <strong class="font-semibold text-v5-text">{{ periode?.label }}</strong> belum tersedia. Silahkan pilih periode lain atau
              hubungi <strong class="font-semibold text-v5-text">Admin SIMPEG</strong>.
            </p>
          </div>

          <div v-else-if="keadaan === 'sudah-dibuka'" :class="TENGAH" data-testid="slip-sudah-dibuka">
            <span :class="[IKON, 'bg-warning-soft text-warning-strong']"><ScanFace class="h-6 w-6" aria-hidden="true" /></span>
            <h2 :class="JUDUL">Slip Gaji Sudah Dibuka</h2>
            <p :class="TEKS">Slip gaji periode <strong class="font-semibold text-v5-text">{{ periode?.label }}</strong> sudah pernah diakses pada</p>
            <p class="mt-3 rounded-full bg-v5-disabled px-4 py-1.5 text-[0.875rem] font-medium leading-5 text-v5-text" data-testid="slip-waktu-dibuka">
              {{ periode?.viewed_at_wib }}
            </p>
            <p :class="[TEKS, 'mt-3 max-w-sm']">
              Slip gaji hanya bisa dibuka 1 (satu) kali. Untuk membuka kembali, silahkan hubungi <strong class="font-semibold text-v5-text">Admin SIMPEG</strong>.
            </p>
          </div>

          <div v-else-if="keadaan === 'tersedia'" :class="TENGAH" data-testid="slip-tersedia">
            <span :class="[IKON, 'bg-success-soft text-success-strong']"><FileText class="h-6 w-6" aria-hidden="true" /></span>
            <h2 :class="JUDUL">Data Slip Gaji Tersedia</h2>
            <p :class="TEKS">Slip gaji periode <strong class="font-semibold text-v5-text">{{ periode?.label }}</strong> siap untuk diakses.</p>
            <p class="mt-2 text-[0.875rem] font-medium leading-5 text-warning-strong">Perhatian: Slip hanya dapat dibuka 1 kali.</p>
            <UiButton class="mt-5" data-testid="slip-lihat" @click="dialog = true">Lihat Slip Gaji</UiButton>
          </div>

          <template v-else-if="keadaan === 'terbuka' && slip">
            <SlipGajiKartu :slip="slip" />
            <UiNotice appearance="v5" tone="info">Slip gaji ini bersifat otomatis dan dihasilkan oleh sistem.</UiNotice>
          </template>
        </div>
      </UiCard>
    </div>

    <BukaSlipDialog v-model:open="dialog" :label="periode?.label ?? ''" :busy="membuka" :error="galatBuka" @confirm="buka" />
  </RedesignShell>
</template>
