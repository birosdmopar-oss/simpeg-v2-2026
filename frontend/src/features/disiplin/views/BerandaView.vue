<script setup lang="ts">
/**
 * Beranda pegawai Disiplin (PRD §7.8 K-49, prototipe v31 `vBeranda()`; tanpa frame Figma, PN-D7): tentang layanan, ajakan lapor
 * lewat WBS Kemenpar (`wbs_url`; kosong → tombol nonaktif + tooltip, AC-D08.7), ringkasan keputusan + koreksi data milik sendiri,
 * statistik anonim tahun berjalan ("<5" dari server, AC-D08.6), tautan Dashboard Disiplin (aktif sejak MAKE-511). Data `GET saya/beranda`; halaman
 * tidak memuat nomor kasus, nama, unit, atau rincian keputusan (AC-D08.5). Menggulir normal (bukan halaman tabel).
 */
import { ArrowRight, ExternalLink } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiContentSkeleton, UiNotice, UiTooltip } from '@/shared/ui'

import { AJAKAN_WBS, ALASAN_WBS_KOSONG, DASAR_LAYANAN, TENTANG_LAYANAN } from '../constants'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { BerandaSaya } from '../types'

const data = ref<BerandaSaya | null>(null)
const memuat = ref(true)
const galat = ref('')

onMounted(async () => {
  try {
    data.value = await disiplinService.beranda()
  } catch (err) {
    galat.value = pesanGalat(err, 'Beranda gagal dimuat.')
  } finally {
    memuat.value = false
  }
})
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-beranda">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Disiplin Terintegrasi</h1>
        <p class="text-sm text-v5-text-secondary">
          Penanganan dugaan pelanggaran disiplin pegawai Kementerian Pariwisata secara objektif, akuntabel, dan terdokumentasi.
        </p>
      </div>

      <UiContentSkeleton v-if="memuat" />
      <UiNotice v-else-if="galat" tone="danger" data-testid="disiplin-beranda-galat">{{ galat }}</UiNotice>

      <template v-else-if="data">
        <div class="grid gap-4 lg:grid-cols-2">
          <UiCard title="Tentang layanan ini" data-testid="disiplin-beranda-tentang">
            <p class="text-sm text-slate-700">{{ TENTANG_LAYANAN }}</p>
            <p class="mt-2 text-xs text-slate-500">{{ DASAR_LAYANAN }}</p>
          </UiCard>
          <UiCard title="Ingin melaporkan dugaan pelanggaran?" data-testid="disiplin-beranda-wbs">
            <p class="text-sm text-slate-700">{{ AJAKAN_WBS }}</p>
            <div class="mt-3">
              <a
                v-if="data.wbs_url"
                :href="data.wbs_url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-2 rounded-lg bg-v5-primary px-4 py-2 text-sm font-medium text-white hover:opacity-90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                data-testid="disiplin-beranda-wbs-buka"
              >
                Buka WBS Kemenpar <ExternalLink class="size-4" aria-hidden="true" />
                <span class="sr-only">(membuka tab baru)</span>
              </a>
              <!-- AC-D08.7: `aria-disabled` (bukan atribut disabled) agar tetap dapat difokus dan tooltip alasannya terbaca. -->
              <UiTooltip v-else :content="ALASAN_WBS_KOSONG">
                <button
                  type="button"
                  aria-disabled="true"
                  class="inline-flex cursor-not-allowed items-center gap-2 rounded-lg bg-v5-disabled px-4 py-2 text-sm font-medium text-v5-text-disabled focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                  data-testid="disiplin-beranda-wbs-buka"
                  @click.prevent
                >
                  Buka WBS Kemenpar
                </button>
              </UiTooltip>
            </div>
          </UiCard>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
          <UiCard title="Keputusan dan permohonan Anda" data-testid="disiplin-beranda-milik">
            <dl class="divide-y divide-slate-100 text-sm">
              <div class="flex items-center justify-between py-2">
                <dt class="text-slate-700">Keputusan disiplin</dt>
                <dd class="font-semibold text-slate-900" data-testid="disiplin-beranda-keputusan">{{ data.keputusan }}</dd>
              </div>
              <div class="flex items-center justify-between py-2">
                <dt class="text-slate-700">Permohonan koreksi data yang sedang diproses</dt>
                <dd class="font-semibold text-slate-900" data-testid="disiplin-beranda-koreksi">{{ data.koreksi_data_diproses }}</dd>
              </div>
            </dl>
            <div class="mt-3 flex flex-wrap gap-2">
              <UiButton variant="secondary" appearance="outline" :to="{ name: 'disiplin-keputusan' }" data-testid="disiplin-beranda-ke-keputusan">Keputusan Saya</UiButton>
              <UiButton variant="secondary" appearance="outline" :to="{ name: 'disiplin-koreksi-data' }" data-testid="disiplin-beranda-ke-koreksi">Koreksi Data</UiButton>
            </div>
            <p class="mt-2 text-xs text-slate-500">Rincian keputusan hanya dapat dilihat oleh Anda.</p>
          </UiCard>
          <UiCard :title="`Statistik ${data.statistik.tahun} (anonim)`" data-testid="disiplin-beranda-statistik">
            <dl class="divide-y divide-slate-100 text-sm">
              <div class="flex items-center justify-between py-2">
                <dt class="text-slate-700">Kasus teregistrasi</dt>
                <dd class="font-semibold text-slate-900" data-testid="disiplin-beranda-stat-teregistrasi">{{ data.statistik.teregistrasi }}</dd>
              </div>
              <div class="flex items-center justify-between py-2">
                <dt class="text-slate-700">Kasus selesai</dt>
                <dd class="font-semibold text-slate-900" data-testid="disiplin-beranda-stat-selesai">{{ data.statistik.selesai }}</dd>
              </div>
              <div class="flex items-center justify-between py-2">
                <dt class="text-slate-700">Keputusan ditetapkan</dt>
                <dd class="font-semibold text-slate-900" data-testid="disiplin-beranda-stat-keputusan">{{ data.statistik.keputusan_ditetapkan }}</dd>
              </div>
            </dl>
            <p class="mt-2 text-xs text-slate-500">Angka di bawah 5 ditampilkan "&lt;5" agar tidak dapat dikenali.</p>
            <div class="mt-2">
              <RouterLink
                :to="{ name: 'disiplin-dashboard' }"
                class="inline-flex items-center gap-1 rounded text-sm font-medium text-brand-link hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                data-testid="disiplin-beranda-dashboard"
              >
                Lihat Dashboard Disiplin <ArrowRight class="size-4" aria-hidden="true" />
              </RouterLink>
            </div>
          </UiCard>
        </div>
      </template>
    </section>
  </RedesignShell>
</template>
