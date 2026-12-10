<script setup lang="ts">
/**
 * Detail Review (CR-241, P5-c; role 1/3) — `/notifikasi/butuh-approval/:jenis/:id` — dan Detail History hanya-baca —
 * `/notifikasi/histori-approval/:jenis/:id` (`meta.mode` = `review` | `histori`). `GET notifikasi/approval/{jenis}/{id}`
 * (bentuk datar sejajar CR-242). Figma Flow 13 `2446:36005` / Flow 14 `2452:41585`, `2452:42417`.
 *
 * - Informasi Pengajuan (`UiDescriptionList`), penanda "Pengajuan Sendiri" (P-13), Status Pengajuan (`UiStepper chip`, tahap
 *   dari server), Perubahan Data (biodata Menunggu: Sekarang ↔ Diajukan; selain itu Diajukan saja — tanpa snapshot, P-6),
 *   Dokumen Pendukung (`UiBarisBerkas`, unduh lewat endpoint berlingkup proses), alert hasil + alasan untuk pengajuan final.
 * - Mode review dengan `aksi.proses`: Tolak / Setujui lewat `ApprovalDialog` (alasan wajib hanya Tolak, 255 byte); `versi` dikirim.
 *   409/404 → toast berpesan server + muat ulang halaman (menjadi hasil final atau "tidak ditemukan"). Sukses → toast teks
 *   main, ringkasan dimuat ulang, kembali ke antrean (filter/halaman terpulihkan).
 * - Mode histori: tanpa tombol aksi.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { galatKonflikProses } from '@/features/kepegawaian/kunciPengajuan'
import { isApiError } from '@/lib/axios'
import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import type { ApprovalAksi, ApprovalPayload } from '@/shared/components/approvalActions'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import {
  UiBadge,
  UiBarisBerkas,
  UiButton,
  UiCard,
  UiContentSkeleton,
  UiDescriptionList,
  UiNotice,
  UiStateMessage,
  UiStepper,
  tipeStateGalat,
  useToast,
  type DescriptionItem,
  type StateMessageType,
  type Step,
} from '@/shared/ui'

import PerubahanApprovalTabel, { type BarisApproval } from '../components/PerubahanApprovalTabel.vue'
import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { teksHasilProses, teksTampilApproval } from '../detailApproval'
import { formatWaktuPengajuan, NADA_STATUS_PENGAJUAN, pathAman } from '../pengajuan'
import { BUTUH_APPROVAL_ROUTE, HISTORI_APPROVAL_ROUTE } from '../routes.notifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import type { BerkasApproval, DetailApproval } from '../types'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { muatUlang: muatUlangRingkasan } = useRingkasanNotifikasi()

const histori = computed(() => route.meta.mode === 'histori')
const namaInduk = computed(() => (histori.value ? 'History Approval' : 'Butuh Approval'))
const ruteInduk = computed(() => (histori.value ? HISTORI_APPROVAL_ROUTE : BUTUH_APPROVAL_ROUTE))
const judulHalaman = computed(() => (histori.value ? 'Detail Pengajuan' : 'Detail Review'))
const crumbs = computed(() => [
  { label: 'Beranda', to: { name: 'home' } },
  { label: namaInduk.value, to: { name: ruteInduk.value } },
  { label: judulHalaman.value },
])

const jenis = computed(() => String(route.params.jenis ?? ''))
const id = computed(() => String(route.params.id ?? ''))

const detail = ref<DetailApproval | null>(null)
const memuat = ref(false)
const galat = ref<{ tipe: StateMessageType; pesan: string; tidakAda: boolean } | null>(null)
const mengunduh = ref<string | null>(null)
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = null
  try {
    const hasil = await notifikasiService.detailApproval(jenis.value, id.value)
    if (saya !== token) return
    detail.value = hasil
  } catch (e) {
    if (saya !== token) return
    detail.value = null
    const tidakAda = isApiError(e) && e.status === 404
    galat.value = {
      tipe: tipeStateGalat(e),
      pesan: tidakAda ? 'Pengajuan tidak ditemukan atau di luar lingkup Anda.' : isApiError(e) && e.message ? e.message : 'Detail pengajuan gagal dimuat.',
      tidakAda,
    }
  } finally {
    if (saya === token) memuat.value = false
  }
}

// F-5: params kosong (rute sudah berpindah, mis. setelah Setujui/Kembali) → tidak memuat.
watch(
  [jenis, id],
  () => {
    if (jenis.value && id.value) void muat()
  },
  { immediate: true },
)

// F-2: setelah muat ulang (mis. 409 → pengajuan final, tombol pemicu dialog hilang) fokus dikembalikan ke judul/galat.
const judulRef = ref<HTMLElement | null>(null)
const galatRef = ref<HTMLElement | null>(null)
async function fokusHasil(): Promise<void> {
  await nextTick()
  ;(judulRef.value ?? galatRef.value)?.focus()
}

// ── Ringkasan ────────────────────────────────────────────────────────────────────────────────────────────────────
const info = computed<DescriptionItem[]>(() => {
  const d = detail.value
  if (!d) return []
  return [
    { key: 'pengaju', label: 'Pengaju', value: d.nama },
    { key: 'nip', label: 'NIP', value: d.nip },
    { key: 'satker', label: 'Satuan Kerja', value: d.satker },
    { key: 'jenis', label: 'Jenis Data', value: d.label_jenis },
    { key: 'tgl-pengajuan', label: 'Tanggal Pengajuan', value: formatWaktuPengajuan(d.tanggal_pengajuan) },
    { key: 'tgl-keputusan', label: 'Tanggal Keputusan', value: formatWaktuPengajuan(d.tanggal_diproses) },
    { key: 'approver', label: 'Approver', value: d.approver?.nama ?? null },
  ]
})

const tahap = computed<Step[]>(() =>
  (detail.value?.tahap ?? []).map((t) => ({ label: t.label, state: t.state, nama: t.nama_petugas, waktu: t.waktu ? formatWaktuPengajuan(t.waktu) : null })),
)

/** Biodata Menunggu = Sekarang ↔ Diajukan; selain itu Diajukan saja (P-6, tanpa snapshot historis). */
// F-4: `perubahan: []` (sama dengan data aktif) → jatuh ke `nilai_diajukan`.
const adaSekarang = computed(() => !histori.value && (detail.value?.perubahan?.length ?? 0) > 0)
const baris = computed<BarisApproval[]>(() => {
  const d = detail.value
  if (!d) return []
  if (adaSekarang.value && d.perubahan) {
    return d.perubahan.map((p) => ({ kunci: p.field, label: p.label, sekarang: teksTampilApproval(p.lama_tampil, p.lama), diajukan: teksTampilApproval(p.baru_tampil, p.baru) }))
  }
  if (d.nilai_diajukan.length > 0) return d.nilai_diajukan.map((n) => ({ kunci: n.field, label: n.label, diajukan: teksTampilApproval(n.nilai_tampil, n.nilai) }))
  return (d.perubahan ?? []).map((p) => ({ kunci: p.field, label: p.label, diajukan: teksTampilApproval(p.baru_tampil, p.baru) }))
})

const berkasAman = computed(() => (detail.value?.berkas ?? []).filter((b) => pathAman(b.url_unduh) !== null))
const urlSumber = computed(() => pathAman(detail.value?.tautan.fe_sumber))
const bisaProses = computed(() => !histori.value && detail.value?.aksi.proses === true)

// ── Navigasi ─────────────────────────────────────────────────────────────────────────────────────────────────────
/** Kembali ke antrean/histori; dari antrean membawa balik filter & halaman (riwayat peramban atau query rute). */
function kembali(): void {
  const sebelum = (router.options.history.state as { back?: string | null }).back
  // F-3: hanya bila entri sebelumnya persis halaman antrean/histori (bukan Detail Review jenis lain).
  if (typeof sebelum === 'string' && sebelum.split('?')[0] === router.resolve({ name: ruteInduk.value }).path) {
    router.back()
    return
  }
  void router.push({ name: ruteInduk.value, query: route.query })
}

// ── Berkas ───────────────────────────────────────────────────────────────────────────────────────────────────────
async function unduh(b: BerkasApproval): Promise<void> {
  if (mengunduh.value) return
  mengunduh.value = b.url_unduh
  try {
    simpanBerkas(await notifikasiService.unduhBerkasApproval(b))
  } catch (e) {
    const pesan =
      isApiError(e) && e.status === 403 ? 'Berkas tidak dapat diunduh dari lingkup Anda.' : isApiError(e) && e.message ? e.message : 'Berkas gagal diunduh. Coba lagi.'
    toast.error(pesan)
  } finally {
    mengunduh.value = null
  }
}

// ── Proses ───────────────────────────────────────────────────────────────────────────────────────────────────────
const dialogOpen = ref(false)
const dialogMode = ref<ApprovalAksi>('setujui')
const sibuk = ref(false)
const galatProses = ref('')

function bukaProses(mode: ApprovalAksi): void {
  dialogMode.value = mode
  galatProses.value = ''
  dialogOpen.value = true
}

async function onConfirm(payload: ApprovalPayload): Promise<void> {
  const d = detail.value
  if (!d || sibuk.value) return
  sibuk.value = true
  galatProses.value = ''
  try {
    await notifikasiService.prosesApproval(d, { aksi: payload.aksi, reason_note: payload.reason_note })
    dialogOpen.value = false
    toast.success(teksHasilProses(d, payload.aksi))
    void muatUlangRingkasan()
    kembali()
  } catch (e) {
    const konflik = galatKonflikProses(e)
    if (konflik) {
      toast.error(konflik.pesan)
      dialogOpen.value = false
      void muatUlangRingkasan()
      await muat()
      await fokusHasil()
      return
    }
    galatProses.value = (isApiError(e) ? Object.values(e.errors ?? {})[0]?.[0] : undefined) ?? describeApiError(e).message
  } finally {
    sibuk.value = false
  }
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard glass :title="judulHalaman" data-testid="detail-approval-page" :data-mode="histori ? 'histori' : 'review'">
      <UiContentSkeleton v-if="memuat && !detail" varian="detail" label="Memuat detail pengajuan" data-testid="detail-approval-loading" />

      <div v-else-if="galat" ref="galatRef" tabindex="-1" class="outline-none" data-testid="detail-approval-galat" :data-state="galat.tidakAda ? 'tidak-ada' : galat.tipe">
        <UiStateMessage :type="galat.tidakAda ? 'no-data' : galat.tipe" :title="galat.pesan" compact>
          <template #actions>
            <UiButton v-if="!galat.tidakAda" variant="primary" data-testid="detail-approval-muat-ulang" @click="muat">
              {{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}
            </UiButton>
            <UiButton variant="secondary" data-testid="detail-approval-kembali-galat" @click="kembali">Kembali ke {{ namaInduk }}</UiButton>
          </template>
        </UiStateMessage>
      </div>

      <div v-else-if="detail" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <h2 ref="judulRef" tabindex="-1" class="text-[1.0625rem] font-semibold leading-6 text-v5-text outline-none" data-testid="detail-approval-judul">{{ detail.label_jenis }}</h2>
            <UiBadge v-if="detail.milik_sendiri" tone="info" size="md" dot data-testid="detail-approval-sendiri">Pengajuan Sendiri</UiBadge>
          </div>
          <UiBadge :tone="NADA_STATUS_PENGAJUAN[detail.status]" dot size="md" :data-status="detail.status" data-testid="detail-approval-status">
            {{ detail.status_label }}
          </UiBadge>
        </div>

        <UiNotice v-if="detail.status === 1" tone="success" appearance="v5" title="Pengajuan disetujui" data-testid="detail-approval-hasil">
          <template v-if="detail.reason_note"><span data-testid="detail-approval-alasan">{{ detail.reason_note }}</span></template>
        </UiNotice>
        <UiNotice v-else-if="detail.status === 2" tone="danger" appearance="v5" title="Pengajuan ditolak" data-testid="detail-approval-hasil">
          <span v-if="detail.reason_note" data-testid="detail-approval-alasan">{{ detail.reason_note }}</span>
        </UiNotice>

        <section class="rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="detail-approval-info">
          <h3 id="detail-approval-info" class="mb-4 text-[0.9375rem] font-semibold text-v5-text">Informasi Pengajuan</h3>
          <UiDescriptionList :items="info" testid="detail-approval-info-list" />
        </section>

        <section v-if="tahap.length" aria-labelledby="detail-approval-tahap" data-testid="detail-approval-tahap">
          <h3 id="detail-approval-tahap" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Status Pengajuan</h3>
          <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Daftar tahap pengajuan">
            <UiStepper :steps="tahap" variant="chip" size="besar" aria-label="Tahap pengajuan" />
          </div>
        </section>

        <section v-if="baris.length" aria-labelledby="detail-approval-perubahan" data-testid="detail-approval-perubahan">
          <h3 id="detail-approval-perubahan" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Perubahan Data</h3>
          <PerubahanApprovalTabel :baris="baris" :dengan-sekarang="adaSekarang" />
        </section>

        <section v-if="berkasAman.length" aria-labelledby="detail-approval-berkas" data-testid="detail-approval-berkas">
          <h3 id="detail-approval-berkas" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Dokumen Pendukung</h3>
          <div class="flex flex-col gap-2">
            <UiBarisBerkas
              v-for="(b, i) in berkasAman"
              :key="b.url_unduh"
              :nama="b.nama_berkas || b.label"
              :ekstensi="b.format ?? ''"
              bisa-unduh
              :mengunduh="mengunduh === b.url_unduh"
              :disabled="mengunduh !== null && mengunduh !== b.url_unduh"
              :testid="`detail-approval-berkas-${i}`"
              @unduh="unduh(b)"
            />
          </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
          <UiButton v-if="urlSumber" variant="secondary" appearance="ghost" data-testid="detail-approval-sumber" @click="router.push(urlSumber)">
            Buka halaman sumber
          </UiButton>
          <UiButton variant="secondary" data-testid="detail-approval-kembali" @click="kembali">Kembali ke {{ namaInduk }}</UiButton>
          <template v-if="bisaProses">
            <UiButton variant="error" appearance="outline" data-testid="detail-approval-tolak" @click="bukaProses('tolak')">Tolak</UiButton>
            <UiButton variant="primary" data-testid="detail-approval-setujui" @click="bukaProses('setujui')">Setujui</UiButton>
          </template>
        </div>
      </div>

      <ApprovalDialog
        v-if="detail && bisaProses"
        v-model:open="dialogOpen"
        :mode="dialogMode"
        :subject="[detail.label_jenis, detail.nama].filter(Boolean).join(' — ')"
        description="Periksa perubahan yang diajukan sebelum memproses."
        :loading="sibuk"
        :error="galatProses"
        @confirm="onConfirm"
      />
    </UiCard>
  </RedesignShell>
</template>
