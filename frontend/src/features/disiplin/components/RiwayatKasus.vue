<script setup lang="ts">
/** Tab Riwayat (`GET kasus/{id}/riwayat`): log tahap (durasi hari kerja, lewat batas) dan unggahan dokumen. */
import { onMounted, ref } from 'vue'

import { UiBadge, UiNotice, UiTableSkeleton } from '@/shared/ui'

import { NAMA_TAHAP } from '../constants'
import { formatWaktu } from '../kasus'
import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { RiwayatKasus, RiwayatTahap } from '../types'

const props = defineProps<{ idKasus: number }>()

const data = ref<RiwayatKasus | null>(null)
const galat = ref('')

const JENIS: Record<RiwayatTahap['jenis'], string> = {
  tahap: 'Tahap',
  buka_kembali: 'Dibuka kembali',
  tidak_lanjut: 'Tidak dilanjutkan',
  koreksi: 'Koreksi data',
}

/** CR-412: "Tahap 5 · Keputusan" (spasi tidak lagi hilang karena pemadatan spasi template). */
const judul = (r: RiwayatTahap): string => (r.jenis === 'tahap' && r.tahap ? `${JENIS.tahap} ${r.tahap} · ${NAMA_TAHAP[r.tahap]}` : JENIS[r.jenis])

onMounted(async () => {
  try {
    data.value = await disiplinService.riwayat(props.idKasus)
  } catch (err) {
    galat.value = pesanGalat(err, 'Riwayat gagal dimuat.')
  }
})
</script>

<template>
  <div data-testid="disiplin-tab-riwayat">
    <UiNotice v-if="galat" tone="danger">{{ galat }}</UiNotice>
    <UiTableSkeleton v-else-if="!data" :rows="3" :cols="4" label="Memuat riwayat" />
    <template v-else>
      <ol class="space-y-3">
        <li v-for="r in data.tahap" :key="r.id" class="rounded-lg border border-slate-200 px-4 py-3 text-sm">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-medium text-slate-900">
              {{ judul(r) }}
            </span>
            <UiBadge v-if="r.lewat" tone="danger" size="sm">Lewat batas</UiBadge>
          </div>
          <p class="text-xs text-slate-500">
            {{ formatWaktu(r.mulai) }}<template v-if="r.selesai"> – {{ formatWaktu(r.selesai) }}</template>
            <template v-if="r.hari_kerja !== null"> · {{ r.hari_kerja }} HK<template v-if="r.batas_hari"> dari batas {{ r.batas_hari }} HK</template></template>
            <template v-if="r.oleh"> · {{ r.oleh }}</template>
          </p>
          <p v-if="r.catatan" class="mt-1 whitespace-pre-line text-slate-700">{{ r.catatan }}</p>
        </li>
      </ol>
      <h3 v-if="data.dokumen.length" class="mb-2 mt-6 text-sm font-semibold text-slate-900">Unggahan dokumen</h3>
      <ul class="space-y-1 text-sm">
        <li v-for="d in data.dokumen" :key="d.id" class="text-slate-700">
          {{ formatWaktu(d.dibuat_pada) }} · {{ d.kode }} v{{ d.versi }} · {{ d.nama_berkas }}<template v-if="d.oleh"> · {{ d.oleh }}</template>
        </li>
      </ul>
    </template>
  </div>
</template>
