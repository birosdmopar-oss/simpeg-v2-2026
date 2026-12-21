<script setup lang="ts">
/**
 * Halaman Arsip (F-10 Tahap 1, MAKE-091; PRD F-10 §5, §9): `/arsip` = pemilih pegawai (role 1/3/4/5; role 2/6/7 sudah
 * dialihkan ke arsip sendiri oleh route), `/arsip/:nip` = folder arsip pegawai itu (grid kartu per jenis riwayat + folder
 * "Semua berkas"). Data dari `GET pegawai/{nip}/arsip`; tanpa data contoh. Lingkup/izin ditegakkan server (403/404 tampil
 * sebagai pesan); guard FE hanya UX. Semua teks diinterpolasi (tanpa `v-html`).
 *
 * CR-234 (P5/P6, putusan Horii 07-12): judul "Arsip Kepegawaian" (legacy `Arsip.php:55`) di dalam kartu kaca V5; kotak cari
 * pemilih memakai `UiPencarianServer`. Halaman berisi grid kartu, bukan tabel → menggulir normal (tanpa `page-fill`).
 * Figma V5 untuk halaman Arsip belum ada (AGENTS §3.6): pola mengikuti halaman V5 lain (Manajemen Akun).
 */
import { UserRound } from 'lucide-vue-next'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiButton, UiCard, UiStateMessage } from '@/shared/ui'
import type { Crumb } from '@/shared/ui'

import type { ArsipFolderResponse } from '../arsip.types'
import { simpanFolderArsip } from '../arsip.cache'
import { namaPegawaiArsip } from '../arsip.utils'
import ArsipFolderGrid from '../components/arsip/ArsipFolderGrid.vue'
import ArsipPemilihPegawai from '../components/arsip/ArsipPemilihPegawai.vue'
import { describeApiError } from '../services/apiErrors'
import { arsipService } from '../services/arsip.service'

const route = useRoute()
const router = useRouter()

const nip = computed(() => (typeof route.params.nip === 'string' ? route.params.nip : ''))
const data = ref<ArsipFolderResponse | null>(null)
const loading = ref(false)
const failure = ref<string | null>(null)

let permintaan = 0
async function muat(): Promise<void> {
  const ini = ++permintaan
  data.value = null
  failure.value = null
  if (nip.value === '') {
    loading.value = false
    return
  }
  loading.value = true
  try {
    const hasil = await arsipService.folder(nip.value)
    if (ini !== permintaan) return
    data.value = hasil
    simpanFolderArsip(nip.value, hasil)
  } catch (error) {
    if (ini !== permintaan) return
    failure.value = describeApiError(error).message
  } finally {
    if (ini === permintaan) loading.value = false
  }
}
watch(nip, () => void muat(), { immediate: true })

const namaPegawai = computed(() => (data.value ? namaPegawaiArsip(data.value.pegawai) : ''))

const crumbs = computed<Crumb[]>(() => {
  if (nip.value === '') return [{ label: 'Arsip' }]
  return [{ label: 'Arsip', to: { name: 'arsip' } }, { label: namaPegawai.value || 'Pegawai' }]
})

function pilihPegawai(pilihan: string): void {
  void router.push({ name: 'arsip-pegawai', params: { nip: pilihan } })
}
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <UiCard glass flush data-testid="arsip-page" :aria-busy="loading">
      <template #header>
        <h1 class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text" data-testid="arsip-judul">Arsip Kepegawaian</h1>
        <p v-if="data" class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary" data-testid="arsip-pegawai-nama">{{ namaPegawai }}</p>
        <p v-else-if="nip === ''" class="mt-0.5 text-[0.8125rem] leading-5 text-v5-text-secondary">Pilih pegawai untuk melihat arsip berkasnya.</p>
      </template>
      <template v-if="nip !== ''" #actions>
        <UiButton variant="secondary" :to="{ name: 'pegawai-detail', params: { nip } }" data-testid="arsip-ke-detail">
          <template #icon-left><UserRound class="h-4 w-4" aria-hidden="true" /></template>
          Data Pegawai
        </UiButton>
      </template>

      <div v-if="nip === ''" class="border-t border-white/60 p-5">
        <div class="max-w-xl"><ArsipPemilihPegawai @pilih="pilihPegawai" /></div>
      </div>

      <div v-else class="flex flex-col gap-4 border-t border-white/60 p-5">
        <UiStateMessage v-if="failure" type="error" :title="failure" compact data-testid="arsip-failure" />
        <div v-else-if="loading" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-hidden="true" data-testid="arsip-memuat">
          <div v-for="n in 4" :key="n" class="h-[7.5rem] animate-pulse rounded-v5-lg bg-white/70" />
        </div>
        <template v-else-if="data">
          <UiStateMessage v-if="data.total === 0" type="no-data" title="Pegawai ini belum memiliki berkas arsip." compact data-testid="arsip-kosong" />
          <ArsipFolderGrid
            v-else
            :nip="data.pegawai.nip"
            :folder="data.folder"
            :total="data.total"
            :total-hilang="data.total_hilang"
            :total-tak-dapat-dibuka="data.total_tak_dapat_dibuka"
          />
        </template>
      </div>
    </UiCard>
  </RedesignShell>
</template>
