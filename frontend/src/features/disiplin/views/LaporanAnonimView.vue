<script setup lang="ts">
/**
 * Unduh Laporan — statistik anonim SK F.6 (PRD §7.10, prototipe v31 `vPublik()`; P; tanpa frame Figma, PN-D7). Pratinjau
 * `GET laporan-anonim?periode=` (jumlah 0–4 → "<5", persen/median "—" bila dasar < 5 — dihitung server, asumsi 6 MAKE-510) +
 * unduhan XLSX/PDF (`format=`; diaudit server `dis_laporan_unduh`, AC-D09.7) lewat `UiExportMenu`. Menggulir normal.
 */
import { ArrowLeft } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiContentSkeleton, UiExportMenu, UiNotice, UiSelect, type ExportFormat } from '@/shared/ui'

import { CATATAN_LAPORAN_ANONIM, DESKRIPSI_LAPORAN_ANONIM } from '../constants'
import { opsiPeriode } from '../laporan'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { LaporanAnonim } from '../types'

const tahun = new Date().getFullYear()
const opsi = opsiPeriode(tahun, true)
const periode = ref(`tahun-${tahun}`)
const data = ref<LaporanAnonim | null>(null)
const memuat = ref(true)
const galat = ref('')
const mengunduh = ref(false)
const pesan = ref('')
let urutan = 0

const FORMAT: ExportFormat[] = [
  { key: 'xlsx', isi: 'Statistik anonim' },
  { key: 'pdf', isi: 'Statistik anonim' },
]

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.laporanAnonim(periode.value)
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Pratinjau laporan gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function pilihPeriode(v: string | number | null): void {
  periode.value = String(v ?? `tahun-${tahun}`)
  pesan.value = ''
  void muat()
}

async function unduh(format: ExportFormat['key']): Promise<void> {
  if (format === 'csv') return
  mengunduh.value = true
  galat.value = ''
  pesan.value = ''
  try {
    simpanBerkas(await disiplinService.unduhLaporanAnonim(periode.value, format))
    pesan.value = 'Laporan diunduh. Unduhan tercatat di Jejak Audit.'
  } catch (err) {
    galat.value = pesanGalat(err, 'Laporan gagal diunduh.')
  } finally {
    mengunduh.value = false
  }
}

const labelPeriode = computed(() => data.value?.periode.label ?? opsi.find((o) => o.value === periode.value)?.label ?? '')

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-laporan">
      <div>
        <UiButton variant="secondary" appearance="ghost" size="sm" :to="{ name: 'disiplin-dashboard' }" data-testid="disiplin-laporan-kembali">
          <ArrowLeft class="size-4" aria-hidden="true" /> Kembali ke Dashboard
        </UiButton>
      </div>
      <div class="max-w-3xl">
        <h1 class="text-xl font-semibold text-slate-900">Unduh Laporan</h1>
        <p class="text-sm text-v5-text-secondary">{{ DESKRIPSI_LAPORAN_ANONIM }}</p>
      </div>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-laporan-galat">{{ galat }}</UiNotice>
      <UiNotice v-if="pesan" tone="success" data-testid="disiplin-laporan-pesan">{{ pesan }}</UiNotice>

      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <UiCard flush :title="`Pratinjau · ${labelPeriode}`">
          <UiContentSkeleton v-if="memuat && !data" />
          <div v-else class="scrollbar-slim overflow-x-auto">
            <table class="min-w-full text-sm" data-testid="disiplin-laporan-tabel">
              <caption class="sr-only">Statistik anonim penanganan disiplin, {{ labelPeriode }}</caption>
              <thead class="bg-slate-50">
                <tr>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Indikator</th>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Nilai</th>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Definisi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="i in data?.indikator ?? []" :key="i.kode" :data-testid="`disiplin-laporan-${i.kode}`">
                  <th scope="row" class="px-4 py-3 text-left font-normal text-slate-800">{{ i.label }}</th>
                  <td class="whitespace-nowrap px-4 py-3 font-semibold tabular-nums text-slate-900">{{ i.nilai }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ i.definisi }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </UiCard>
        <aside class="flex flex-col gap-4">
          <UiCard>
            <div class="flex flex-col gap-4">
              <UiSelect :model-value="periode" :options="opsi" label="Periode" data-testid="disiplin-laporan-periode" @update:model-value="pilihPeriode" />
              <UiExportMenu :formats="FORMAT" label="Unduh laporan" :loading="mengunduh" :disabled="memuat" testid="disiplin-laporan-unduh" @select="unduh" />
            </div>
          </UiCard>
          <p class="text-xs text-slate-500">{{ CATATAN_LAPORAN_ANONIM }}</p>
        </aside>
      </div>
    </section>
  </RedesignShell>
</template>
