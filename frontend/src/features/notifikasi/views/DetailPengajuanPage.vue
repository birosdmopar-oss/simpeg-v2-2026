<script setup lang="ts">
/**
 * Detail Pengajuan pegawai (CR-242, P-7; role 2/6/7) — `/notifikasi/pengajuan/:jenis/:id` (= `url_fe` server),
 * `GET notifikasi/pengajuan/{jenis}/{id}`. Figma Flow 08 `2442:15636` (Menunggu), `2442:17867` (Disetujui), `2442:18985`
 * (Ditolak), `2478:48730` (riwayat disetujui).
 *
 * Hanya data kontrak (tanpa skema):
 * - Judul = `label_jenis` + badge status server; alasan tolak (`reason_note`) di Alert merah.
 * - Informasi Pengajuan: Jenis, Tanggal Pengajuan, Tanggal Diproses, Approver (`approver.nama`, "—" bila belum).
 *   Tidak ada Nomor Pengajuan `#PGJ-…` (M-5), Pengaju, alur "Sudah Dilihat Admin", Riwayat Status (M-4), "Digantikan"
 *   (K-4), "Lihat di Arsip" — data tidak ada di server.
 * - Biodata Menunggu: tabel perubahan "Sekarang ↔ Diajukan" (`PerubahanBiodataTabel`, sama dengan Data Umum). Selain itu
 *   tabel nilai yang diajukan (Kolom · Diajukan), label dari descriptor server (K-8).
 * - Dokumen Pendukung: `UiBarisBerkas` per `berkas[]`, Unduh lewat endpoint yang sudah ada (`url_unduh`).
 * - Membuka detail pengajuan yang belum dibaca (`dibaca === false`) menandainya dibaca (`POST notifikasi/baca`, id sama),
 *   lalu ringkasan lonceng dimuat ulang. 404 → pesan server tanpa "Muat Ulang".
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import PerubahanBiodataTabel from '@/features/kepegawaian/components/PerubahanBiodataTabel.vue'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import {
  UiBadge,
  UiBarisBerkas,
  UiButton,
  UiCard,
  UiContentSkeleton,
  UiNotice,
  UiStateMessage,
  tipeStateGalat,
  useToast,
  type StateMessageType,
} from '@/shared/ui'
import { formatTanggalIndonesia } from '@/shared/utils/dateTime'

import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { formatWaktuPengajuan, NADA_STATUS_PENGAJUAN, pathAman, teksNilai, teksPenandaBerkas } from '../pengajuan'
import { notifikasiService } from '../services/notifikasi.service'
import type { BerkasPengajuan, DetailPengajuan } from '../types'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { muatUlang: muatUlangRingkasan } = useRingkasanNotifikasi()

const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Notifikasi', to: { name: 'notifikasi', query: { tab: 'pengajuan' } } }, { label: 'Detail Pengajuan' }]

const jenis = computed(() => String(route.params.jenis ?? ''))
const id = computed(() => String(route.params.id ?? ''))

const detail = ref<DetailPengajuan | null>(null)
const memuat = ref(false)
const galat = ref<{ tipe: StateMessageType; pesan: string; tidakAda: boolean } | null>(null)
const mengunduh = ref<string | null>(null)
let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  memuat.value = true
  galat.value = null
  try {
    const hasil = await notifikasiService.detailPengajuan(jenis.value, id.value)
    if (saya !== token) return
    detail.value = hasil
    if (hasil.dibaca === false) void tandaiDibaca(hasil.id)
  } catch (e) {
    if (saya !== token) return
    detail.value = null
    galat.value = {
      tipe: tipeStateGalat(e),
      pesan: isApiError(e) && e.message ? e.message : 'Detail pengajuan gagal dimuat.',
      tidakAda: isApiError(e) && e.status === 404,
    }
  } finally {
    if (saya === token) memuat.value = false
  }
}

async function tandaiDibaca(idNotif: string): Promise<void> {
  try {
    await notifikasiService.baca({ ids: [idNotif] })
    void muatUlangRingkasan()
  } catch {
    // Penanda dibaca gagal tidak menghalangi detail; badge diperbarui pada polling berikutnya.
  }
}

watch([jenis, id], () => void muat(), { immediate: true })

/** CR-242 R1 (F-4): tautan Kelola Data dan berkas hanya bila path relatif aman. */
const urlKelola = computed(() => pathAman(detail.value?.url_kelola_data))
const berkasAman = computed(() => (detail.value?.berkas ?? []).filter((b) => pathAman(b.url_unduh) !== null))

const perubahan = computed(() =>
  detail.value?.perubahan
    ? detail.value.perubahan.map((p) => ({ kolom: p.field, lama: p.lama_tampil ?? teksNilai(p.lama), baru: p.baru_tampil ?? teksNilai(p.baru) }))
    : null,
)

/** Nilai yang diajukan: kosong → "—"; tanggal `YYYY-MM-DD` → "3 Maret 2021"; boolean → Ya/Tidak. */
function tampilNilai(nilai: unknown): string {
  if (nilai === null || nilai === undefined || nilai === '') return '—'
  if (typeof nilai === 'boolean') return nilai ? 'Ya' : 'Tidak'
  const penanda = teksPenandaBerkas(nilai)
  if (penanda !== null) return penanda
  if (typeof nilai === 'object') return '—'
  const teks = String(nilai)
  return /^\d{4}-\d{2}-\d{2}$/.test(teks) ? formatTanggalIndonesia(teks) : teks
}

async function unduh(b: BerkasPengajuan): Promise<void> {
  if (mengunduh.value) return
  mengunduh.value = b.url_unduh
  try {
    simpanBerkas(await notifikasiService.unduhBerkasPengajuan(b))
  } catch (e) {
    toast.error(isApiError(e) && e.message ? e.message : 'Berkas gagal diunduh. Coba lagi.')
  } finally {
    mengunduh.value = null
  }
}

function kembali(): void {
  void router.push({ name: 'notifikasi', query: { tab: 'pengajuan' } })
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard glass title="Detail Pengajuan" data-testid="detail-pengajuan-page">
      <UiContentSkeleton v-if="memuat && !detail" data-testid="detail-pengajuan-loading" />

      <div v-else-if="galat" data-testid="detail-pengajuan-galat" :data-state="galat.tipe">
        <UiStateMessage :type="galat.tidakAda ? 'no-data' : galat.tipe" :title="galat.pesan" compact>
          <template #actions>
            <UiButton v-if="!galat.tidakAda" variant="primary" data-testid="detail-pengajuan-muat-ulang" @click="muat">
              {{ galat.tipe === 'offline' ? 'Coba Lagi' : 'Muat Ulang' }}
            </UiButton>
            <UiButton variant="secondary" @click="kembali">Kembali ke History</UiButton>
          </template>
        </UiStateMessage>
      </div>

      <div v-else-if="detail" class="flex flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <h2 class="text-[1.0625rem] font-semibold leading-6 text-v5-text" data-testid="detail-pengajuan-judul">{{ detail.label_jenis }}</h2>
          <UiBadge :tone="NADA_STATUS_PENGAJUAN[detail.status]" dot size="md" :data-status="detail.status" data-testid="detail-pengajuan-status">
            {{ detail.status_label }}
          </UiBadge>
        </div>

        <UiNotice v-if="detail.status === 2 && detail.reason_note" tone="danger" appearance="v5" title="Alasan" data-testid="detail-pengajuan-alasan">
          {{ detail.reason_note }}
        </UiNotice>

        <section class="rounded-v5-lg border border-v5-border-subtle bg-white p-5" aria-labelledby="detail-pengajuan-info">
          <h3 id="detail-pengajuan-info" class="mb-4 text-[0.9375rem] font-semibold text-v5-text">Informasi Pengajuan</h3>
          <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2" data-testid="detail-pengajuan-info">
            <div>
              <dt class="text-[0.75rem] text-v5-text-muted">Jenis Pengajuan</dt>
              <dd class="text-[0.875rem] text-v5-text">{{ detail.label_jenis }}</dd>
            </div>
            <div>
              <dt class="text-[0.75rem] text-v5-text-muted">Tanggal Pengajuan</dt>
              <dd class="text-[0.875rem] text-v5-text" data-testid="detail-pengajuan-tgl">{{ formatWaktuPengajuan(detail.tanggal_pengajuan) }}</dd>
            </div>
            <div>
              <dt class="text-[0.75rem] text-v5-text-muted">Tanggal Diproses</dt>
              <dd class="text-[0.875rem] text-v5-text" data-testid="detail-pengajuan-tgl-proses">{{ formatWaktuPengajuan(detail.tanggal_diproses) }}</dd>
            </div>
            <div>
              <dt class="text-[0.75rem] text-v5-text-muted">Approver</dt>
              <dd class="text-[0.875rem] text-v5-text" data-testid="detail-pengajuan-approver">{{ detail.approver?.nama ?? '—' }}</dd>
            </div>
          </dl>
        </section>

        <section v-if="perubahan" aria-labelledby="detail-pengajuan-perubahan" data-testid="detail-pengajuan-perubahan">
          <h3 id="detail-pengajuan-perubahan" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Data yang Diajukan</h3>
          <PerubahanBiodataTabel :perubahan="perubahan" />
        </section>
        <section v-else-if="detail.nilai_diajukan.length" aria-labelledby="detail-pengajuan-nilai" data-testid="detail-pengajuan-nilai">
          <h3 id="detail-pengajuan-nilai" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Data yang Diajukan</h3>
          <div class="overflow-hidden rounded-v5-md border border-slate-200">
            <table class="w-full border-collapse text-left text-body2">
              <thead>
                <tr class="bg-slate-50 text-[0.8125rem] font-semibold text-v5-text">
                  <th scope="col" class="w-2/5 px-3 py-2.5">Kolom</th>
                  <th scope="col" class="px-3 py-2.5">Diajukan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="n in detail.nilai_diajukan" :key="n.field" :data-kolom="n.field">
                  <td class="px-3 py-2.5 text-v5-text-muted [overflow-wrap:anywhere]">{{ n.label }}</td>
                  <td class="px-3 py-2.5 font-medium text-v5-text [overflow-wrap:anywhere]">{{ n.nilai_tampil ?? tampilNilai(n.nilai) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section v-if="berkasAman.length" aria-labelledby="detail-pengajuan-berkas" data-testid="detail-pengajuan-berkas">
          <h3 id="detail-pengajuan-berkas" class="mb-3 text-[0.9375rem] font-semibold text-v5-text">Dokumen Pendukung</h3>
          <div class="flex flex-col gap-2">
            <UiBarisBerkas
              v-for="(b, i) in berkasAman"
              :key="b.url_unduh"
              :nama="b.nama_berkas || b.label"
              :ekstensi="b.format ?? ''"
              bisa-unduh
              :mengunduh="mengunduh === b.url_unduh"
              :disabled="mengunduh !== null && mengunduh !== b.url_unduh"
              :testid="`detail-pengajuan-berkas-${i}`"
              @unduh="unduh(b)"
            />
          </div>
        </section>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <UiButton variant="secondary" data-testid="detail-pengajuan-kembali" @click="kembali">Kembali ke History</UiButton>
          <UiButton v-if="urlKelola" variant="primary" data-testid="detail-pengajuan-kelola" @click="router.push(urlKelola)">
            Lihat di Kelola Data
          </UiButton>
        </div>
      </div>
    </UiCard>
  </RedesignShell>
</template>
