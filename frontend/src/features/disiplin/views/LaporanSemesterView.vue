<script setup lang="ts">
/**
 * Laporan Pelaksanaan Semester (PRD §6.2, §7.10; prototipe v31 `vSemester()`; P; tanpa frame Figma, PN-D7). Pilih semester +
 * tahun → `GET laporan-semester` (angka asli, monitoring internal SK F.1/F.3/F.4); unduh XLSX/PDF (`laporan-semester/{format}`,
 * diaudit server). Indikator di luar sistem tampil catatannya ("dilengkapi manual oleh Biro SDMO"). Menggulir normal.
 */
import { computed, onMounted, ref } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiCard, UiContentSkeleton, UiExportMenu, UiNotice, UiSelect, type ExportFormat } from '@/shared/ui'

import { CATATAN_LAPORAN_SEMESTER, DESKRIPSI_LAPORAN_SEMESTER } from '../constants'
import { opsiTahun, semesterBerjalan } from '../laporan'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { IndikatorSemester, LaporanSemester } from '../types'

const sekarang = new Date()
const OPSI_SEMESTER = [
  { value: '1', label: 'Semester I (Januari–Juni)' },
  { value: '2', label: 'Semester II (Juli–Desember)' },
]
const opsiThn = opsiTahun(sekarang.getFullYear())
const semester = ref<'1' | '2'>(String(semesterBerjalan(sekarang)) as '1' | '2')
const tahun = ref(String(sekarang.getFullYear()))
const data = ref<LaporanSemester | null>(null)
const memuat = ref(true)
const galat = ref('')
const mengunduh = ref(false)
const pesan = ref('')
let urutan = 0

const FORMAT: ExportFormat[] = [
  { key: 'pdf', isi: 'Laporan semester' },
  { key: 'xlsx', isi: 'Laporan semester' },
]

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.laporanSemester(Number(semester.value) as 1 | 2, Number(tahun.value))
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Laporan semester gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function pilihSemester(v: string | number | null): void {
  semester.value = String(v) === '1' ? '1' : '2'
  pesan.value = ''
  void muat()
}

function pilihTahun(v: string | number | null): void {
  tahun.value = String(v ?? sekarang.getFullYear())
  pesan.value = ''
  void muat()
}

async function unduh(format: ExportFormat['key']): Promise<void> {
  if (format === 'csv') return
  mengunduh.value = true
  galat.value = ''
  pesan.value = ''
  try {
    simpanBerkas(await disiplinService.unduhLaporanSemester(Number(semester.value) as 1 | 2, Number(tahun.value), format))
    pesan.value = 'Laporan semester diunduh. Unduhan tercatat di Jejak Audit.'
  } catch (err) {
    galat.value = pesanGalat(err, 'Laporan semester gagal diunduh.')
  } finally {
    mengunduh.value = false
  }
}

/** Rincian ringkas di bawah nilai: per sumber "label: n", per tahap "n Registrasi: tepat/selesai". */
function rincian(i: IndikatorSemester): string[] {
  if (!i.rincian) return []
  return i.rincian.map((r) => {
    if ('tahap' in r) return `${r.tahap} ${r.label}: ${r.tepat} / ${r.selesai} tepat`
    return `${r.label}: ${r.jumlah}`
  })
}

const judul = computed(() => `Semester ${semester.value === '1' ? 'I' : 'II'} ${tahun.value}`)

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-semester">
      <div class="max-w-3xl">
        <h1 class="text-xl font-semibold text-slate-900">Laporan Pelaksanaan Semester</h1>
        <p class="text-sm text-v5-text-secondary">{{ DESKRIPSI_LAPORAN_SEMESTER }}</p>
      </div>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-semester-galat">{{ galat }}</UiNotice>
      <UiNotice v-if="pesan" tone="success" data-testid="disiplin-semester-pesan">{{ pesan }}</UiNotice>

      <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <UiCard flush :title="judul">
          <UiContentSkeleton v-if="memuat && !data" />
          <div v-else class="scrollbar-slim overflow-x-auto">
            <table class="min-w-full text-sm" data-testid="disiplin-semester-tabel">
              <caption class="sr-only">Indikator laporan pelaksanaan {{ judul }}</caption>
              <thead class="bg-slate-50">
                <tr>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Acuan</th>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Indikator</th>
                  <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Nilai</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="i in data?.indikator ?? []" :key="i.kode" :data-testid="`disiplin-semester-${i.kode}`">
                  <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-500">{{ i.acuan }}</td>
                  <th scope="row" class="px-4 py-3 text-left font-normal text-slate-800">{{ i.label }}</th>
                  <td class="px-4 py-3">
                    <span v-if="i.nilai !== null" class="font-semibold text-slate-900">{{ i.nilai }}</span>
                    <span v-else class="text-slate-500">{{ i.catatan }}</span>
                    <ul v-if="rincian(i).length" class="mt-1 text-xs text-slate-500">
                      <li v-for="(r, k) in rincian(i)" :key="k">{{ r }}</li>
                    </ul>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </UiCard>
        <aside class="flex flex-col gap-4">
          <UiCard>
            <div class="flex flex-col gap-4">
              <UiSelect :model-value="semester" :options="OPSI_SEMESTER" label="Semester" data-testid="disiplin-semester-pilih" @update:model-value="pilihSemester" />
              <UiSelect :model-value="tahun" :options="opsiThn" label="Tahun" data-testid="disiplin-semester-tahun" @update:model-value="pilihTahun" />
              <UiExportMenu :formats="FORMAT" label="Unduh laporan semester" :loading="mengunduh" :disabled="memuat" testid="disiplin-semester-unduh" @select="unduh" />
            </div>
          </UiCard>
          <p class="text-xs text-slate-500">{{ CATATAN_LAPORAN_SEMESTER }}</p>
        </aside>
      </div>
    </section>
  </RedesignShell>
</template>
