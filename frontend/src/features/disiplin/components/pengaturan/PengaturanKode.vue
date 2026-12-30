<script setup lang="ts">
/**
 * Pengaturan › Kode alasan dan jenis dokumen (PRD §7.10; prototipe v31 tab "Kode alasan dan jenis dokumen"; A). Hanya baca
 * (`GET pengaturan/kode-alasan`, `GET pengaturan/jenis-dokumen`; kontrak MAKE-503). Dua tabel dalam satu area gulir.
 */
import { onMounted, ref } from 'vue'

import { UiBadge, UiCard, UiNotice, UiTableSkeleton } from '@/shared/ui'

import { LABEL_KELOMPOK_ALASAN } from '../../constants'
import { disiplinService, pesanGalat } from '../../services/disiplin.service'
import type { JenisDokumen, KodeAlasan } from '../../types'

const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
const kode = ref<KodeAlasan[]>([])
const dokumen = ref<JenisDokumen[]>([])
const memuat = ref(true)
const galat = ref('')

onMounted(async () => {
  try {
    ;[kode.value, dokumen.value] = await Promise.all([disiplinService.kodeAlasan(), disiplinService.jenisDokumen()])
  } catch (err) {
    galat.value = pesanGalat(err, 'Kode alasan dan jenis dokumen gagal dimuat.')
  } finally {
    memuat.value = false
  }
})
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col gap-4" data-testid="disiplin-pengaturan-kode">
    <UiNotice v-if="galat" tone="danger">{{ galat }}</UiNotice>
    <UiCard flush fill>
      <div class="table-fill scrollbar-slim overflow-auto">
        <div class="grid gap-0 xl:grid-cols-2 xl:divide-x xl:divide-slate-100">
          <table class="min-w-full text-sm" data-testid="disiplin-kode-alasan">
            <caption class="px-4 pt-3 text-left text-sm font-semibold text-slate-900">Kode alasan</caption>
            <thead class="bg-slate-50">
              <tr>
                <th scope="col" :class="TH">Kode</th>
                <th scope="col" :class="TH">Alasan</th>
                <th scope="col" :class="TH">Dipakai di</th>
                <th scope="col" :class="TH">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="memuat"><td colspan="4" class="p-0"><UiTableSkeleton :rows="6" :cols="4" label="Memuat kode alasan" /></td></tr>
              <tr v-for="k in memuat ? [] : kode" :key="k.kode">
                <td class="px-4 py-2 font-mono text-slate-900">{{ k.kode }}</td>
                <td class="px-4 py-2 text-slate-800">{{ k.alasan }}</td>
                <td class="px-4 py-2 text-slate-600">{{ LABEL_KELOMPOK_ALASAN[k.kelompok] ?? k.kelompok }}</td>
                <td class="px-4 py-2"><UiBadge :tone="k.status === 1 ? 'success' : 'neutral'" size="sm">{{ k.status === 1 ? 'Aktif' : 'Tidak Aktif' }}</UiBadge></td>
              </tr>
            </tbody>
          </table>
          <table class="min-w-full text-sm" data-testid="disiplin-jenis-dokumen">
            <caption class="px-4 pt-3 text-left text-sm font-semibold text-slate-900">Jenis dokumen</caption>
            <thead class="bg-slate-50">
              <tr>
                <th scope="col" :class="TH">Kode</th>
                <th scope="col" :class="TH">Jenis dokumen</th>
                <th scope="col" :class="TH">Tahap</th>
                <th scope="col" :class="TH">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="memuat"><td colspan="4" class="p-0"><UiTableSkeleton :rows="6" :cols="4" label="Memuat jenis dokumen" /></td></tr>
              <tr v-for="d in memuat ? [] : dokumen" :key="d.kode">
                <td class="px-4 py-2 font-mono text-slate-900">{{ d.kode }}</td>
                <td class="px-4 py-2 text-slate-800">{{ d.nama }}</td>
                <td class="px-4 py-2 text-slate-600">{{ d.tahap ?? 'Koreksi' }}</td>
                <td class="px-4 py-2"><UiBadge :tone="d.status === 1 ? 'success' : 'neutral'" size="sm">{{ d.status === 1 ? 'Aktif' : 'Tidak Aktif' }}</UiBadge></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </UiCard>
  </div>
</template>
