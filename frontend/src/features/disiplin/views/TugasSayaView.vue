<script setup lang="ts">
/**
 * Tugas Saya — PIC Disiplin (PRD §6.2, prototipe v28 `vTugas`; tanpa frame Figma, PN-D7). KPI + kasus berjalan yang perlu
 * ditindak, urut tenggat terdekat (`GET disiplin/tugas`).
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { UiButton, UiCard, UiNotice, UiPagination, UiStatTile } from '@/shared/ui'

import KasusTable from '../components/KasusTable.vue'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { KasusItem, Tugas } from '../types'

const PER_HALAMAN = 20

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

function buka(item: KasusItem): void {
  void router.push({ name: 'disiplin-kasus-detail', params: { id: item.id } })
}

onMounted(muat)
</script>

<template>
  <section class="page-fill flex flex-col gap-4" data-testid="disiplin-tugas">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Tugas Saya</h1>
        <p class="text-sm text-v5-text-secondary">Kasus disiplin berjalan yang perlu Anda tindak lanjuti, diurutkan dari tenggat terdekat.</p>
      </div>
      <UiButton :to="{ name: 'disiplin-registrasi' }" data-testid="disiplin-tugas-registrasi">+ Registrasi Temuan</UiButton>
    </div>

    <div class="grid gap-3 sm:grid-cols-3" data-testid="disiplin-kpi">
      <UiStatTile label="Perlu dilengkapi" :value="data?.kpi.perlu_ditindak ?? '—'" tone="info" outlined />
      <UiStatTile label="Lewat tenggat" :value="data?.kpi.lewat_tenggat ?? '—'" tone="danger" outlined />
      <UiStatTile label="Permohonan koreksi data" :value="data?.kpi.koreksi_data ?? '—'" tone="warning" outlined />
    </div>

    <UiNotice v-if="galat" tone="danger" data-testid="disiplin-tugas-galat">{{ galat }}</UiNotice>

    <UiCard flush fill>
      <KasusTable :items="data?.items ?? []" :memuat="memuat" kosong="Tidak ada tugas yang perlu ditindak." @buka="buka" />
    </UiCard>

    <UiPagination v-if="data && data.total > PER_HALAMAN" :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />
  </section>
</template>
