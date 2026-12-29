<script setup lang="ts">
/** Tab Dokumen: semua versi dokumen kasus (versi terbaru dulu), tiap versi bisa diunduh (satu aksi → tombol ikon). */
import { Download } from 'lucide-vue-next'
import { computed } from 'vue'

import { UiBadge, UiIconButton } from '@/shared/ui'

import { useUnduhDokumen } from '../composables/useUnduhDokumen'
import { formatTanggal, formatUkuran, formatWaktu } from '../kasus'
import type { DokumenKasus } from '../types'

const props = defineProps<{ idKasus: number; dokumen: DokumenKasus[] }>()

const { mengunduh, unduh } = useUnduhDokumen(() => props.idKasus)

const baris = computed(() =>
  props.dokumen.flatMap((d) =>
    [...d.versi].sort((a, b) => b.versi - a.versi).map((v) => ({ ...v, nama_jenis: d.nama, aktif: d.aktif?.id === v.id })),
  ),
)

const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
</script>

<template>
  <div class="scrollbar-slim overflow-x-auto" data-testid="disiplin-tab-dokumen">
    <table class="min-w-full text-sm">
      <thead class="bg-slate-50">
        <tr>
          <th scope="col" :class="TH">Dokumen</th>
          <th scope="col" :class="TH">Versi</th>
          <th scope="col" :class="TH">Berkas</th>
          <th scope="col" :class="TH">Nomor / tanggal</th>
          <th scope="col" :class="TH">Diunggah</th>
          <th scope="col" :class="[TH, 'sticky right-0 bg-slate-50 text-right']">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-if="baris.length === 0">
          <td colspan="6" class="p-0"><div class="isi-kosong px-4 py-6 text-center text-slate-500">Belum ada dokumen.</div></td>
        </tr>
        <tr v-for="v in baris" :key="v.id" class="group">
          <td class="px-4 py-3">
            <p class="font-medium text-slate-900">{{ v.kode }}</p>
            <p class="text-xs text-slate-500">{{ v.nama_jenis }}</p>
          </td>
          <td class="whitespace-nowrap px-4 py-3">
            v{{ v.versi }}
            <UiBadge v-if="v.aktif" tone="success" size="sm" class="ml-1">Aktif</UiBadge>
            <p v-if="v.kode_alasan" class="text-xs text-slate-500">Alasan {{ v.kode_alasan }}</p>
          </td>
          <td class="px-4 py-3 text-slate-700">{{ v.nama_berkas }} <span class="text-xs text-slate-500">({{ formatUkuran(v.ukuran) }})</span></td>
          <td class="px-4 py-3 text-slate-700">{{ v.nomor || '—' }} · {{ formatTanggal(v.tanggal) }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ formatWaktu(v.dibuat_pada) }}</td>
          <td class="sticky right-0 bg-white px-4 py-3 text-right group-hover:bg-slate-50">
            <UiIconButton
              :icon="Download"
              :label="`Unduh ${v.kode} versi ${v.versi}`"
              :disabled="mengunduh !== null"
              disabled-reason="Sedang mengunduh"
              :testid="`disiplin-unduh-${v.id}`"
              @click="unduh(v)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
