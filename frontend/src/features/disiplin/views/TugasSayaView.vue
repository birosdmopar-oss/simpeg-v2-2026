<script setup lang="ts">
/**
 * Tugas Saya — PIC Disiplin (PRD §6.2, prototipe v31 `vTugas`; tanpa frame Figma, PN-D7). KPI + kasus berjalan yang perlu
 * ditindak, urut tenggat terdekat (`GET disiplin/tugas`). MAKE-509: permohonan koreksi data dari pegawai (`GET koreksi-data`,
 * status `diajukan`) di tab kedua [I] supaya halaman tetap `page-fill` dengan satu tabel bergulir (AGENTS.md §3.4).
 */
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiNotice, UiPagination, UiStatTile, UiTabs } from '@/shared/ui'

import KasusTable from '../components/KasusTable.vue'
import KoreksiDataTable from '../components/KoreksiDataTable.vue'
import { BATAS_MENDEKATI_TENGGAT_HK } from '../constants'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import { muatSaya } from '../stores/disiplin'
import type { Halaman, KasusItem, KoreksiData, Tugas } from '../types'

const PER_HALAMAN = 20
const LABEL_MENDEKATI = `Mendekati tenggat (≤ ${BATAS_MENDEKATI_TENGGAT_HK} HK)`

const router = useRouter()
const data = ref<Tugas | null>(null)
const memuat = ref(true)
const galat = ref('')
const halaman = ref(1)
let urutan = 0

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.tugas(halaman.value, PER_HALAMAN)
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Daftar tugas gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

// Permohonan koreksi data (tab kedua).
const tab = ref<'kasus' | 'koreksi'>('kasus')
const koreksi = ref<Halaman<KoreksiData> | null>(null)
const memuatKoreksi = ref(false)
const galatKoreksi = ref('')
const halamanKoreksi = ref(1)
let urutanKoreksi = 0
const tabs = computed(() => [
  { value: 'kasus', label: 'Kasus perlu ditindak' },
  { value: 'koreksi', label: `Permohonan koreksi data${data.value ? ` (${data.value.kpi.koreksi_data})` : ''}` },
])

async function muatKoreksi(): Promise<void> {
  const ke = ++urutanKoreksi
  memuatKoreksi.value = true
  galatKoreksi.value = ''
  try {
    const hasil = await disiplinService.koreksiData('diajukan', halamanKoreksi.value, PER_HALAMAN)
    if (ke === urutanKoreksi) koreksi.value = hasil
  } catch (err) {
    if (ke === urutanKoreksi) galatKoreksi.value = pesanGalat(err, 'Permohonan koreksi data gagal dimuat.')
  } finally {
    if (ke === urutanKoreksi) memuatKoreksi.value = false
  }
}

function pilihTab(v: string): void {
  tab.value = v === 'koreksi' ? 'koreksi' : 'kasus'
  if (tab.value === 'koreksi' && koreksi.value === null) void muatKoreksi()
}

function keHalamanKoreksi(p: number): void {
  halamanKoreksi.value = p
  void muatKoreksi()
}

function sesudahDiproses(): void {
  void muatKoreksi()
  void muat()
  void muatSaya(true)
}

function buka(item: KasusItem): void {
  void router.push({ name: 'disiplin-kasus-detail', params: { id: item.id } })
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="page-fill flex flex-col gap-4" data-testid="disiplin-tugas">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Tugas Saya</h1>
          <p class="text-sm text-v5-text-secondary">Kasus disiplin berjalan yang perlu Anda tindak lanjuti, diurutkan dari tenggat terdekat.</p>
        </div>
        <UiButton :to="{ name: 'disiplin-registrasi' }" data-testid="disiplin-tugas-registrasi">+ Registrasi Temuan</UiButton>
      </div>

      <!-- CR-268: urutan kartu mengikuti [P vTugas()] v31; kasus "Menunggu putusan" tidak dihitung mendekati/lewat tenggat (server). -->
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="disiplin-kpi">
        <UiStatTile label="Perlu dilengkapi" :value="data?.kpi.perlu_ditindak ?? '—'" tone="info" outlined data-testid="disiplin-kpi-perlu" />
        <UiStatTile :label="LABEL_MENDEKATI" :value="data?.kpi.mendekati_tenggat ?? '—'" tone="warning" outlined data-testid="disiplin-kpi-mendekati" />
        <UiStatTile label="Lewat tenggat" :value="data?.kpi.lewat_tenggat ?? '—'" tone="danger" outlined data-testid="disiplin-kpi-lewat" />
        <UiStatTile label="Permohonan koreksi data" :value="data?.kpi.koreksi_data ?? '—'" tone="primary" outlined data-testid="disiplin-kpi-koreksi" />
      </div>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-tugas-galat">{{ galat }}</UiNotice>

      <UiTabs :model-value="tab" :items="tabs" variant="underline-v5" aria-label="Daftar tugas" data-testid="disiplin-tugas-tab" @update:model-value="pilihTab" />

      <template v-if="tab === 'kasus'">
        <UiCard flush fill role="tabpanel" aria-label="Kasus perlu ditindak">
          <KasusTable :items="data?.items ?? []" :memuat="memuat" kosong="Tidak ada tugas yang perlu ditindak." @buka="buka" />
        </UiCard>
        <UiPagination v-if="data && data.total > PER_HALAMAN" :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
      </template>
      <template v-else>
        <UiNotice v-if="galatKoreksi" tone="danger" data-testid="disiplin-koreksi-galat-muat">{{ galatKoreksi }}</UiNotice>
        <UiCard flush fill role="tabpanel" aria-label="Permohonan koreksi data">
          <KoreksiDataTable :items="koreksi?.items ?? []" :memuat="memuatKoreksi" @diproses="sesudahDiproses" />
        </UiCard>
        <UiPagination
          v-if="koreksi && koreksi.total > PER_HALAMAN"
          :page="halamanKoreksi"
          :per-page="PER_HALAMAN"
          :total="koreksi.total"
          :disabled="memuatKoreksi"
          @update:page="keHalamanKoreksi"
        />
      </template>
    </section>
  </RedesignShell>
</template>
