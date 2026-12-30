<script setup lang="ts">
/**
 * Keputusan Saya — pegawai (PRD §6.2/§7.8, prototipe v31 `vKeputusan()`; tanpa frame Figma, PN-D7). Data `GET saya/keputusan`
 * (DTO pegawai tanpa pelapor/uraian/penandatangan/diktum, AC-D07.12). Per keputusan: bar 4 langkah (`kemajuan`), kartu
 * keputusan + unduh D5.1/D6.1, kartu hak upaya administratif selama `upaya.bisa_dicatat` (AC-D08.1; CR-409: juga sesudah batas P07, dengan
 * peringatan) dengan kalimat pemutus
 * + jabatan pejabat penetap (keputusan 5 Sahisnu), status Dicabut/Dibatalkan, dampak sesudah efektif, dan ajakan Koreksi Data.
 * Keputusan yang baru dibuka ditandai dilihat (BPD-10, `POST …/dilihat` sekali; galat diabaikan).
 */
import { Download } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiContentSkeleton, UiNotice, UiPagination, UiStateMessage, UiStepper, useToast, type Step } from '@/shared/ui'

import { CATATAN_UPAYA_BERJALAN, LABEL_STATUS_KEPUTUSAN, NADA_STATUS_KEPUTUSAN } from '../constants'
import { formatBulan, formatTanggal, kalimatBatasUpaya, kalimatHakUpaya, labelJenisUpaya } from '../kasus'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { Halaman, KeputusanSaya } from '../types'

const PER_HALAMAN = 10

const toast = useToast()
const data = ref<Halaman<KeputusanSaya> | null>(null)
const memuat = ref(true)
const galat = ref('')
const halaman = ref(1)
const mengunduh = ref<string | null>(null)
let urutan = 0

/** Bar 4 langkah: langkah selesai = done; langkah pertama yang belum = current (kecuali keputusan dibatalkan/tidak terbukti). */
function langkah(item: KeputusanSaya): Step[] {
  const pertamaBelum = item.kemajuan.findIndex((l) => !l.selesai)
  return item.kemajuan.map((l, i) => ({
    label: l.label,
    state: l.selesai ? 'done' : i === pertamaBelum ? 'current' : 'todo',
    nama: l.keterangan ? (/^\d{4}-\d{2}-\d{2}$/.test(l.keterangan) ? formatTanggal(l.keterangan) : l.keterangan.replace(/(\d{4}-\d{2}-\d{2})/, (t) => formatTanggal(t))) : null,
  }))
}

const dok = (item: KeputusanSaya, kode: string) => item.dokumen.find((d) => d.kode === kode) ?? null
const batal = (item: KeputusanSaya) => ['dibatalkan_koreksi', 'dicabut', 'dibatalkan'].includes(item.status)

async function unduh(item: KeputusanSaya, kode: string): Promise<void> {
  const d = dok(item, kode)
  if (!d || mengunduh.value !== null) return
  mengunduh.value = `${item.id}-${kode}`
  try {
    simpanBerkas(await disiplinService.unduhBerkasSaya(item.id, d))
  } catch (err) {
    toast.error(pesanGalat(err, 'Berkas gagal diunduh.'))
  } finally {
    mengunduh.value = null
  }
}

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.keputusanSaya(halaman.value, PER_HALAMAN)
    if (ke !== urutan) return
    data.value = hasil
    // BPD-10: penanda pertama kali dilihat; tidak menghalangi tampilan.
    for (const item of hasil.items.filter((i) => i.dilihat_pada === null)) void disiplinService.dilihat(item.id).catch(() => undefined)
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Keputusan gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-keputusan-saya">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Keputusan Saya</h1>
        <p class="text-sm text-v5-text-secondary">Keputusan yang disampaikan kepada Anda, hak Anda, dan dampaknya.</p>
      </div>

      <UiContentSkeleton v-if="memuat && !data" />
      <UiNotice v-else-if="galat" tone="danger" data-testid="disiplin-keputusan-galat">{{ galat }}</UiNotice>
      <UiStateMessage
        v-else-if="data && data.items.length === 0"
        type="no-data"
        title="Belum ada keputusan"
        description="Belum ada keputusan disiplin yang disampaikan kepada Anda. Keputusan muncul di sini setelah Biro SDMO mencatat penyampaiannya (Tahap 6)."
        data-testid="disiplin-keputusan-kosong"
      />

      <article v-for="item in data?.items ?? []" :key="item.id" class="flex flex-col gap-4" :data-testid="`disiplin-keputusan-${item.id}`">
        <UiCard>
          <UiStepper :steps="langkah(item)" variant="chip" size="besar" :aria-label="`Kemajuan keputusan ${item.nomor}`" :data-testid="`disiplin-keputusan-langkah-${item.id}`" />
        </UiCard>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
          <div class="flex flex-col gap-4">
            <UiCard>
              <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <span class="font-mono text-xs text-slate-500">{{ item.nomor }}</span>
                <UiBadge :tone="NADA_STATUS_KEPUTUSAN[item.status]" :data-testid="`disiplin-keputusan-status-${item.id}`">
                  {{ LABEL_STATUS_KEPUTUSAN[item.status] }}{{ item.tgl_efektif && !batal(item) ? ` · ${formatTanggal(item.tgl_efektif)}` : '' }}
                </UiBadge>
              </div>
              <h2 class="text-lg font-semibold text-slate-900" :data-testid="`disiplin-keputusan-judul-${item.id}`">{{ item.judul }}</h2>
              <p v-if="item.hukuman && !batal(item)" class="text-sm text-slate-700">{{ item.hukuman.nama }}</p>
              <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div>
                  <dt class="text-xs text-slate-500">Nomor keputusan</dt>
                  <dd class="text-slate-900">{{ item.keputusan.nomor ?? '—' }}</dd>
                </div>
                <div>
                  <dt class="text-xs text-slate-500">Tanggal keputusan</dt>
                  <dd class="text-slate-900">{{ formatTanggal(item.keputusan.tanggal) }}</dd>
                </div>
                <div v-if="item.keputusan.pejabat_penetap">
                  <dt class="text-xs text-slate-500">Pejabat yang menetapkan</dt>
                  <dd class="text-slate-900">{{ item.keputusan.pejabat_penetap }}</dd>
                </div>
                <div v-if="item.hasil === 'terbukti' && !batal(item)">
                  <dt class="text-xs text-slate-500">Mulai berlaku</dt>
                  <dd class="text-slate-900">
                    <template v-if="item.tgl_efektif">{{ formatTanggal(item.tgl_efektif) }}</template>
                    <template v-else>
                      {{ formatTanggal(item.rencana_efektif) }}
                      <span class="block text-xs text-slate-500">rencana, bila tidak ada upaya administratif</span>
                    </template>
                  </dd>
                </div>
                <div v-if="item.hasil === 'terbukti' && !batal(item)">
                  <dt class="text-xs text-slate-500">Berakhir</dt>
                  <dd class="text-slate-900">{{ formatTanggal(item.tgl_akhir) }}</dd>
                </div>
              </dl>
              <UiNotice v-if="item.status === 'dicabut' || item.status === 'dibatalkan'" tone="info" class="mt-3" :data-testid="`disiplin-keputusan-batal-${item.id}`">
                Keputusan {{ item.status === 'dicabut' ? 'dicabut' : 'dibatalkan' }} melalui {{ labelJenisUpaya(item.upaya?.pengajuan?.jenis).toLowerCase() }}
                ({{ item.upaya?.pengajuan?.putusan_label ?? '—' }}{{ item.upaya?.pengajuan?.nomor_putusan ? ` · ${item.upaya.pengajuan.nomor_putusan}` : '' }}). Biro SDMO
                memulihkan data dan nama baik Anda secara kedinasan.
              </UiNotice>
              <UiNotice v-else-if="item.status === 'dibatalkan_koreksi'" tone="info" class="mt-3">
                Keputusan dibatalkan melalui koreksi/pemulihan. Pemblokiran dibuka dan riwayat disesuaikan.
              </UiNotice>
              <UiNotice v-else-if="item.status === 'tidak_terbukti'" tone="success" class="mt-3">
                Anda dinyatakan tidak terbukti melakukan pelanggaran. Biro SDMO memulihkan data dan nama baik Anda secara kedinasan.
              </UiNotice>
              <div class="mt-4 flex flex-wrap gap-2">
                <UiButton
                  v-if="dok(item, 'D5.1')"
                  variant="secondary"
                  appearance="outline"
                  size="sm"
                  :loading="mengunduh === `${item.id}-D5.1`"
                  :disabled="mengunduh !== null"
                  :data-testid="`disiplin-keputusan-unduh-d51-${item.id}`"
                  @click="unduh(item, 'D5.1')"
                >
                  <Download class="size-4" aria-hidden="true" /> Unduh keputusan
                </UiButton>
                <UiButton
                  v-if="dok(item, 'D6.1')"
                  variant="secondary"
                  appearance="outline"
                  size="sm"
                  :loading="mengunduh === `${item.id}-D6.1`"
                  :disabled="mengunduh !== null"
                  :data-testid="`disiplin-keputusan-unduh-d61-${item.id}`"
                  @click="unduh(item, 'D6.1')"
                >
                  <Download class="size-4" aria-hidden="true" /> Unduh berita acara
                </UiButton>
              </div>
            </UiCard>

            <!-- Hak / status upaya administratif -->
            <UiCard v-if="item.upaya && !batal(item)" :data-testid="`disiplin-keputusan-upaya-${item.id}`">
              <template v-if="item.upaya.pengajuan">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <p class="text-sm text-slate-900">
                    {{ labelJenisUpaya(item.upaya.pengajuan.jenis) }} diajukan {{ formatTanggal(item.upaya.pengajuan.tgl_pengajuan) }} · dicatat di sistem
                  </p>
                  <UiBadge :tone="item.upaya.pengajuan.putusan ? 'success' : 'info'">{{ item.upaya.pengajuan.putusan ? 'Diputus' : 'Menunggu putusan' }}</UiBadge>
                </div>
                <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                  <div>
                    <dt class="text-xs text-slate-500">Ditujukan kepada</dt>
                    <dd class="text-slate-900">{{ item.upaya.pemutus ?? '—' }}</dd>
                  </div>
                  <div v-if="item.upaya.pengajuan.putusan">
                    <dt class="text-xs text-slate-500">Putusan</dt>
                    <dd class="text-slate-900">
                      {{ item.upaya.pengajuan.putusan_label }}{{ item.upaya.pengajuan.nomor_putusan ? ` · ${item.upaya.pengajuan.nomor_putusan}` : '' }}
                    </dd>
                  </div>
                </dl>
                <p v-if="!item.upaya.pengajuan.putusan" class="mt-3 text-xs text-slate-500">{{ CATATAN_UPAYA_BERJALAN }}</p>
              </template>
              <template v-else-if="item.upaya.bisa_dicatat">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <p class="text-sm font-semibold text-slate-900">Hak {{ labelJenisUpaya(item.upaya.jenis).toLowerCase() }}</p>
                  <UiBadge tone="warning" :data-testid="`disiplin-keputusan-batas-${item.id}`">
                    Batas {{ formatTanggal(item.upaya.batas) }}{{ item.upaya.sisa_hari_kerja !== null ? ` · sisa ${item.upaya.sisa_hari_kerja} HK` : '' }}
                  </UiBadge>
                </div>
                <p class="mt-2 text-sm text-slate-700" :data-testid="`disiplin-keputusan-kalimat-${item.id}`">
                  {{ kalimatHakUpaya(item) }} {{ kalimatBatasUpaya(item) }}
                </p>
                <!-- CR-409 (butir G): sesudah batas P07 pengajuan tetap dapat dicatat, dengan peringatan. -->
                <UiNotice v-if="item.upaya.masa_lewat" tone="warning" class="mt-2" :data-testid="`disiplin-keputusan-lewat-batas-${item.id}`">
                  Masa pengajuan sudah berakhir. Pengajuan tetap dapat dicatat sesuai dokumen; pemutus dapat menetapkan tidak dapat diterima.
                </UiNotice>
                <p class="mt-1 text-xs text-slate-500">
                  Setelah mengajukan, catat di sini dengan mengunggah salinan surat dan tanda terimanya agar Biro SDMO dapat memantau.
                </p>
                <div class="mt-3">
                  <UiButton
                    variant="secondary"
                    appearance="outline"
                    :to="{ name: 'disiplin-keputusan-upaya', params: { id: item.id } }"
                    :data-testid="`disiplin-keputusan-catat-${item.id}`"
                  >
                    Catat pengajuan {{ labelJenisUpaya(item.upaya.jenis).toLowerCase() }}
                  </UiButton>
                </div>
              </template>
              <p v-else class="text-sm text-slate-500" :data-testid="`disiplin-keputusan-tidak-bisa-${item.id}`">{{ item.upaya.alasan_tidak_bisa }}</p>
            </UiCard>
          </div>

          <aside class="flex flex-col gap-4">
            <UiCard v-if="item.dampak" title="Dampak setelah efektif" :data-testid="`disiplin-keputusan-dampak-${item.id}`">
              <dl v-if="item.dampak.berdampak_keuangan" class="mb-3 text-sm">
                <dt class="text-xs text-slate-500">Dampak keuangan</dt>
                <dd class="text-slate-900">
                  {{ item.dampak.dampak_keuangan ?? '—' }}
                  <span v-if="item.dampak.periode_mulai" class="block text-xs text-slate-500">
                    {{ formatBulan(item.dampak.periode_mulai) }}{{ item.dampak.periode_akhir ? ` – ${formatBulan(item.dampak.periode_akhir)}` : '' }}
                  </span>
                </dd>
              </dl>
              <template v-if="item.dampak.blokir.length > 0">
                <div class="overflow-x-auto">
                  <table class="w-full text-left text-sm">
                    <caption class="sr-only">Layanan yang diblokir</caption>
                    <thead class="text-xs text-slate-500">
                      <tr>
                        <th scope="col" class="py-1 pr-2 font-medium">Layanan diblokir</th>
                        <th scope="col" class="py-1 pr-2 font-medium">Sejak</th>
                        <th scope="col" class="py-1 font-medium">Dibuka</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                      <tr v-for="b in item.dampak.blokir" :key="b.jenis">
                        <td class="py-1 pr-2 text-slate-900">{{ b.label }}</td>
                        <td class="py-1 pr-2 text-slate-700">{{ formatTanggal(b.mulai) }}</td>
                        <td class="py-1 text-slate-700">
                          <UiBadge v-if="b.dibuka_pada" tone="success">Dibuka {{ formatTanggal(b.dibuka_pada) }}</UiBadge>
                          <template v-else>Otomatis {{ formatTanggal(b.akhir) }}</template>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <dl class="mt-3 grid gap-2 text-sm">
                  <div>
                    <dt class="text-xs text-slate-500">Dasar</dt>
                    <dd class="text-slate-900">{{ item.keputusan.nomor ?? '—' }} · {{ item.hukuman?.nama ?? '—' }}</dd>
                  </div>
                </dl>
                <p class="mt-2 text-xs text-slate-500">
                  Data keliru? Ajukan koreksi data; PIC Disiplin menyelesaikannya dalam batas waktu layanan (SK Sesmen 116/2026 Lampiran huruf E
                  angka 2 huruf f).
                </p>
              </template>
              <p v-else class="text-sm text-slate-500">Dicatat dalam riwayat disiplin; tidak ada pemblokiran layanan.</p>
            </UiCard>
            <UiCard v-if="item.bisa_koreksi_data" title="Ada data yang keliru?">
              <p class="text-sm text-slate-600">Ajukan koreksi bila data disiplin, pemblokiran, atau potongan tidak sesuai keputusan.</p>
              <div class="mt-3">
                <UiButton :to="{ name: 'disiplin-koreksi-data' }" :data-testid="`disiplin-keputusan-koreksi-${item.id}`">Ajukan koreksi data</UiButton>
              </div>
            </UiCard>
          </aside>
        </div>
      </article>

      <UiPagination v-if="data && data.total > PER_HALAMAN" :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
    </section>
  </RedesignShell>
</template>
