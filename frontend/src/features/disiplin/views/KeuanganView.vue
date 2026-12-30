<script setup lang="ts">
/**
 * Kasus Berdampak Keuangan — Biro Keuangan, menu pertama K (PRD §6.2, §7.10; K-50; prototipe v31 `vKeu()`; tanpa frame
 * Figma, PN-D7). `GET keuangan`: 4 KPI + daftar berhalaman (urut server: perlu tindak lanjut dulu). Aksi baris tunggal →
 * tombol ikon "Buka" (`disiplin-keu-buka-<id>`, AGENTS.md §1) ke Detail Kasus tampilan Biro Keuangan. Halaman tabel →
 * `page-fill` + `table-fill`. Kasus berstatus "Keputusan dibatalkan" tetap tampil tetapi tidak masuk KPI (MAKE-510 asumsi 8).
 * Cakupan bergantung pada K-45 (dampak keuangan seed jenis hukuman).
 */
import { FolderOpen } from 'lucide-vue-next'
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiCard, UiIconButton, UiNotice, UiPagination, UiStatTile, UiTableSkeleton } from '@/shared/ui'

import { DESKRIPSI_KEUANGAN, TONE_STATUS_KEUANGAN, TUGAS_BIRO_KEUANGAN } from '../constants'
import { formatTanggal } from '../kasus'
import { teksPeriodeKeuangan } from '../laporan'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { HalamanKeuangan, KasusKeuangan } from '../types'

const PER_HALAMAN = 20
const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'

const router = useRouter()
const data = ref<HalamanKeuangan | null>(null)
const memuat = ref(true)
const galat = ref('')
const halaman = ref(1)
let urutan = 0

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [data, memuat])

async function muat(): Promise<void> {
  const ke = ++urutan
  memuat.value = true
  galat.value = ''
  try {
    const hasil = await disiplinService.keuangan(halaman.value, PER_HALAMAN)
    if (ke === urutan) data.value = hasil
  } catch (err) {
    if (ke === urutan) galat.value = pesanGalat(err, 'Daftar kasus berdampak keuangan gagal dimuat.')
  } finally {
    if (ke === urutan) memuat.value = false
  }
}

function keHalaman(p: number): void {
  halaman.value = p
  void muat()
}

function buka(item: KasusKeuangan): void {
  void router.push({ name: 'disiplin-kasus-detail', params: { id: item.id } })
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="page-fill flex flex-col gap-4" data-testid="disiplin-keuangan">
      <div class="max-w-3xl">
        <h1 class="text-xl font-semibold text-slate-900">Kasus Berdampak Keuangan</h1>
        <p class="text-sm text-v5-text-secondary">{{ DESKRIPSI_KEUANGAN }}</p>
      </div>

      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-testid="disiplin-keuangan-kpi">
        <UiStatTile label="Perlu tindak lanjut (Tahap 8)" :value="data?.kpi.perlu_tindak_lanjut ?? '—'" tone="warning" outlined data-testid="disiplin-keu-kpi-tindak" />
        <UiStatTile label="Potongan/penyesuaian berjalan" :value="data?.kpi.potongan_berjalan ?? '—'" tone="info" outlined data-testid="disiplin-keu-kpi-berjalan" />
        <UiStatTile label="Menunggu tanggal efektif" :value="data?.kpi.menunggu_tanggal_efektif ?? '—'" tone="violet" outlined data-testid="disiplin-keu-kpi-menunggu" />
        <UiStatTile
          label="Tindak lanjut dimulai tepat periode"
          :value="data ? `${data.kpi.tepat_periode.tepat} / ${data.kpi.tepat_periode.total}` : '—'"
          tone="success"
          outlined
          data-testid="disiplin-keu-kpi-tepat"
        />
      </div>

      <UiNotice v-if="galat" tone="danger" data-testid="disiplin-keuangan-galat">{{ galat }}</UiNotice>

      <UiCard flush fill>
        <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-keuangan-tabel" @scroll.passive="updateActionsShadow">
          <table class="min-w-full text-sm">
            <thead class="bg-slate-50">
              <tr>
                <th scope="col" :class="TH">Nomor kasus</th>
                <th scope="col" :class="TH">Terlapor</th>
                <th scope="col" :class="TH">Dampak keuangan</th>
                <th scope="col" :class="TH">Efektif</th>
                <th scope="col" :class="TH">Periode</th>
                <th scope="col" :class="TH">Status</th>
                <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="memuat">
                <td colspan="7" class="p-0"><UiTableSkeleton :rows="5" :cols="7" label="Memuat kasus berdampak keuangan" /></td>
              </tr>
              <tr v-else-if="(data?.items.length ?? 0) === 0">
                <td colspan="7" class="p-0" data-testid="disiplin-keuangan-kosong"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Tidak ada kasus berdampak keuangan.</div></td>
              </tr>
              <template v-else>
                <tr v-for="row in data?.items ?? []" :key="row.id" class="group" :data-testid="`disiplin-keu-baris-${row.id}`">
                  <td class="whitespace-nowrap px-4 py-3 font-mono text-slate-900">{{ row.nomor }}</td>
                  <td class="px-4 py-3">
                    <p class="text-slate-800">{{ row.terlapor.nama }}</p>
                    <p class="text-xs text-slate-500">{{ row.terlapor.unit || '—' }}</p>
                  </td>
                  <td class="min-w-56 px-4 py-3 text-slate-700">{{ row.dampak_keuangan || row.hukuman?.nama || '—' }}</td>
                  <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ formatTanggal(row.tgl_efektif) }}</td>
                  <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ teksPeriodeKeuangan(row.periode) }}</td>
                  <td class="px-4 py-3">
                    <UiBadge :tone="TONE_STATUS_KEUANGAN[row.status] ?? 'neutral'" size="sm" wrap>{{ row.status_label }}</UiBadge>
                  </td>
                  <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
                    <UiIconButton :icon="FolderOpen" :label="`Buka ${row.nomor}`" :testid="`disiplin-keu-buka-${row.id}`" @click="buka(row)" />
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </UiCard>
      <UiPagination v-if="data && data.total > PER_HALAMAN" :page="halaman" :per-page="PER_HALAMAN" :total="data.total" :disabled="memuat" @update:page="keHalaman" />

      <UiNotice tone="info" data-testid="disiplin-keuangan-tugas"><b>Tugas Biro Keuangan:</b> {{ TUGAS_BIRO_KEUANGAN }}</UiNotice>
    </section>
  </RedesignShell>
</template>
