<script setup lang="ts">
/**
 * Struktur Organisasi (B-19, pemilik WS-2, MAKE-012) — semua pengguna login (legacy `hr/so/full` = sesi,
 * `hr/rwy/jabatan/so` = UL_ALL). Ikut templat legacy so_012025 (keputusan user 13-10-2026): pemilih Kementerian / unit /
 * satker (`?id_unit_satker=`, opsi dari backend, unit 6 tidak bisa dipilih), judul "Struktur Organisasi <unit/satker>",
 * bagan per format (soTemplat.ts). Pemilih bulan sejak Jan 2022 (`?bulan=`, MAKE-013) dan Unduh PDF (TCPDF).
 *
 * CR-270: setiap memuat (termasuk mengganti Unit/Satuan Kerja atau Bulan saat bagan lama sudah ada) isi kartu diganti
 * skeleton "pohon" yang sama dengan muat pertama — judul, keterangan kondisi/periode, dan pohon lama tidak tampil seolah
 * hasil baru — dan Unduh PDF nonaktif. Data lama tetap disimpan agar opsi Unit/Bulan tetap bisa dipilih; respons lama
 * diabaikan lewat token.
 *
 * CR-337: tombol "Pratinjau PDF" membuka dialog penampil PDF (pilihan + bulan aktif) dengan tombol Unduh di dalamnya;
 * "Unduh PDF" langsung tetap ada.
 *
 * CR-349 (Figma Flow 43 `3238:275513`): tombol Pratinjau/Unduh di kepala kartu (tetap berikon, aturan Horii 21-12-2026),
 * baris legenda warna di atas bagan, kotak berwarna per eselon (`OrgChartNode`), keadaan Periode belum aktif (peringatan +
 * tombol PDF nonaktif), Kosong, Gagal memuat, Mengunduh, Gagal unduh; area bagan gulir mendatar (mobile tanpa frame 390 →
 * pola responsif Fase 5, Q-S4). Layar tetap mendatar seperti frame halaman; Es.II bertumpuk hanya di PDF kementerian.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { Download, Eye } from 'lucide-vue-next'
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiNotice, UiSelect, type SelectOption, UiContentSkeleton } from '@/shared/ui'

import OrgChartNode from '../components/OrgChartNode.vue'
import StrukturLegenda from '../components/StrukturLegenda.vue'
import StrukturPdfPratinjauDialog from '../components/StrukturPdfPratinjauDialog.vue'
import { describeApiError } from '../services/apiErrors'
import { simpanBerkas } from '../services/berkasUnduhan'
import { strukturService } from '../services/struktur.service'
import { susunBagan } from '../soTemplat'
import type { StrukturOrganisasi } from '../types'

const route = useRoute()
const router = useRouter()

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Struktur Organisasi' }]

const pilihanAktif = computed<string>({
  get: () => (typeof route.query.id_unit_satker === 'string' && route.query.id_unit_satker !== '' ? route.query.id_unit_satker : '0'),
  set: (value) => void router.replace({ query: { ...route.query, id_unit_satker: value === '0' ? undefined : value } }),
})

const bulan = computed<string>({
  get: () => (typeof route.query.bulan === 'string' ? route.query.bulan : ''),
  set: (value) => void router.replace({ query: { ...route.query, bulan: value || undefined } }),
})

const data = ref<StrukturOrganisasi | null>(null)
const mengunduh = ref(false)
const pratinjauBuka = ref(false)
const memuat = ref(false)
const error = ref('')
/** Galat unduh PDF terpisah dari galat muat: bagan tetap tampil (review FE-2 MAKE-013). */
const errorUnduh = ref('')
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  error.value = ''
  try {
    const hasil = await strukturService.bagan(pilihanAktif.value, bulan.value || undefined)
    if (saya === token) data.value = hasil
  } catch (e) {
    if (saya !== token) return
    data.value = null
    error.value = describeApiError(e).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch([pilihanAktif, bulan], () => void muat(), { immediate: true })

const opsiPilihan = computed<SelectOption[]>(() => [
  { value: '0', label: data.value?.kementerian || 'Kementerian' },
  ...(data.value?.pilihan ?? []).map((p) => ({ value: p.value, label: `${indent(p.level)}${p.label}`, disabled: p.disabled })),
])
const opsiBulan = computed<SelectOption[]>(() => (data.value?.bulan_tersedia ?? []).map((b) => ({ value: b.value, label: b.label })))

async function unduh(): Promise<void> {
  mengunduh.value = true
  errorUnduh.value = ''
  try {
    const berkas = await strukturService.pdf(pilihanAktif.value, data.value?.bulan)
    simpanBerkas(berkas)
  } catch (e) {
    errorUnduh.value = describeApiError(e).message
  } finally {
    mengunduh.value = false
  }
}

const bagan = computed(() => (data.value ? susunBagan(data.value) : []))
/** PDF hanya bila bagan siap dan periode struktur aktif (frame "Periode belum aktif": tombol PDF nonaktif). */
const pdfNonaktif = computed(() => !data.value || memuat.value || !data.value.periode)

/** CR-349: bagan lebih lebar dari kartu → posisi gulir awal di tengah (puncak bagan terlihat, frame Kementerian). */
const areaBagan = ref<HTMLElement | null>(null)
watch(bagan, async () => {
  await nextTick()
  const el = areaBagan.value
  if (el) el.scrollLeft = Math.max(0, (el.scrollWidth - el.clientWidth) / 2)
})
const indent = (level: number): string => (level > 1 ? '─── ' : '─ ')
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard title="Struktur Organisasi">
      <template #actions>
        <UiButton variant="secondary" appearance="soft" :disabled="pdfNonaktif || mengunduh" data-testid="struktur-pratinjau" @click="pratinjauBuka = true">
          <template #icon-left><Eye class="h-4 w-4" aria-hidden="true" /></template>
          Pratinjau PDF
        </UiButton>
        <UiButton variant="secondary" appearance="soft" :loading="mengunduh" :disabled="pdfNonaktif" data-testid="struktur-unduh" @click="unduh">
          <template #icon-left><Download v-if="!mengunduh" class="h-4 w-4" aria-hidden="true" /></template>
          Unduh PDF
        </UiButton>
      </template>
      <div class="mb-4 grid max-w-3xl gap-3 md:grid-cols-[2fr_1fr]">
        <!-- CR-049 D-F14: UiSelect (komponen redesign), bukan <select> native. -->
        <UiSelect v-model="pilihanAktif" label="Unit / Satuan Kerja" :options="opsiPilihan" placeholder="Pilih unit / satuan kerja" data-testid="struktur-pilihan" />
        <UiSelect v-model="bulan" label="Bulan" :options="opsiBulan" placeholder="Bulan ini" clearable data-testid="struktur-bulan" />
      </div>

      <UiNotice v-if="error" tone="danger" title="Gagal memuat struktur organisasi" data-testid="struktur-error">{{ error }}</UiNotice>
      <template v-else>
        <StrukturLegenda class="mb-6" />
        <UiNotice v-if="errorUnduh" tone="danger" title="Gagal mengunduh PDF" class="mb-4" data-testid="struktur-error-unduh">{{ errorUnduh }}</UiNotice>
        <UiContentSkeleton v-if="memuat" varian="pohon" label="Memuat struktur organisasi" data-testid="struktur-memuat" />
        <template v-else-if="data">
          <h2 class="mb-1 text-center text-body1 font-semibold text-v5-text" data-testid="struktur-judul">
            Struktur Organisasi<br />{{ data.judul }}
          </h2>
          <p class="mb-4 text-center text-[0.75rem] leading-4 text-v5-text-secondary" data-testid="struktur-periode">
            Kondisi {{ tgl(data.tanggal) }}<template v-if="data.periode"> · Periode struktur: {{ data.periode.periode_struktur_jabatan }}</template>
          </p>
          <UiNotice v-if="!data.periode" tone="warning" title="Belum ada periode aktif" data-testid="struktur-tanpa-periode">
            Belum ada periode struktur jabatan yang aktif.
          </UiNotice>
          <p v-else-if="bagan.length === 0" class="py-4 text-center text-body2 text-v5-text-secondary" data-testid="struktur-kosong">
            Tidak ada jabatan struktural pada pilihan ini.
          </p>
          <div v-else ref="areaBagan" class="overflow-x-auto pb-4" data-testid="struktur-area-bagan">
            <ul
              class="org-tree flex min-w-max justify-center gap-6"
              :data-format="data.format"
              :aria-label="`Bagan struktur organisasi ${data.judul}`"
              data-testid="struktur-pohon"
            >
              <OrgChartNode v-for="node in bagan" :key="node.id" :node="node" />
            </ul>
          </div>
        </template>
      </template>
    </UiCard>
    <StrukturPdfPratinjauDialog
      v-model:open="pratinjauBuka"
      :id-unit-satker="pilihanAktif"
      :bulan="data?.bulan"
      :judul="data?.judul"
    />
  </RedesignShell>
</template>
