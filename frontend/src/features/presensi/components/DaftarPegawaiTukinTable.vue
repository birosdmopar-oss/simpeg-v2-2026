<script setup lang="ts">
/**
 * Tabel daftar pegawai Laporan Tukin (PRD 5C §7.3; API `GET presensi/tukin/pegawai[-il]`). Kolom mengikuti respons API
 * (Nama + NIP, Gol/Ruang, Jabatan, Eselon, Unit/Satker, Pendidikan, Jenis Pegawai), bukan semua kolom legacy `list_lt.php`.
 * Aksi tombol ikon langsung (AGENTS.md §1, MAKE-099): "Lihat laporan" lalu "Unduh PDF"; testid `tukin-lihat-<nip>` dan
 * `tukin-pdf-<nip>`. Unduh PDF nonaktif (dengan alasan di tooltip) selama satu unduhan berjalan.
 */
import { Download, Eye } from 'lucide-vue-next'
import { ref } from 'vue'

import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiAvatar, UiIconButton, UiTableSkeleton } from '@/shared/ui'

import type { PegawaiTukin } from '../types.laporan.tukin'

/** CR-267: `adaHasil` false (belum ada respons / galat) → teks kosong tidak tampil. */
const props = withDefaults(
  defineProps<{ items: PegawaiTukin[]; memuat?: boolean; mengunduh?: string | null; adaHasil?: boolean }>(),
  { memuat: false, mengunduh: null, adaHasil: true },
)

const emit = defineEmits<{ action: [key: 'lihat' | 'pdf', row: PegawaiTukin] }>()

const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])

const pendidikan = (p: PegawaiTukin['pendidikan']): string => [p.strata, p.jurusan].filter((s) => s !== '').join(' - ')
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto [--table-fill-min:20rem]" @scroll.passive="updateActionsShadow">
    <table class="w-full border-collapse text-left text-body2" data-testid="tukin-pegawai-table">
      <thead>
        <tr class="border-b border-slate-200 font-semibold text-slate-900">
          <th scope="col" class="col-sticky-kiri px-4 py-3">Nama</th>
          <th scope="col" class="px-4 py-3">Gol/Ruang</th>
          <th scope="col" class="px-4 py-3">Jabatan</th>
          <th scope="col" class="px-4 py-3">Eselon</th>
          <th scope="col" class="px-4 py-3">Unit / Satker</th>
          <th scope="col" class="px-4 py-3">Pendidikan</th>
          <th scope="col" class="px-4 py-3">Jenis Pegawai</th>
          <th scope="col" class="sticky right-0 bg-white px-4 py-3 text-right" :class="{ 'shadow-sticky-end': actionsShadow }">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200">
        <tr v-if="memuat && items.length === 0">
          <td colspan="8" class="p-0"><UiTableSkeleton :rows="6" :cols="8" /></td>
        </tr>
        <tr v-else-if="adaHasil && items.length === 0">
          <td colspan="8" class="px-4 py-10 text-center text-slate-500" data-testid="tukin-pegawai-kosong">Tidak ada pegawai untuk filter ini.</td>
        </tr>
        <tr v-for="row in items" v-else :key="row.nip" class="align-top" :data-testid="`tukin-row-${row.nip}`">
          <td class="col-sticky-kiri min-w-[20rem] px-4 py-3">
            <div class="flex items-center gap-3">
              <UiAvatar :name="row.nama" size="md" alt="" />
              <div class="min-w-0">
                <span class="block font-medium text-slate-900">{{ row.nama }}</span>
                <span class="block text-slate-500">{{ row.nip }}</span>
              </div>
            </div>
          </td>
          <td class="px-4 py-3 text-slate-700">{{ row.gol_ruang || '-' }}</td>
          <td class="min-w-[18rem] px-4 py-3 text-slate-700">{{ row.jabatan || '-' }}</td>
          <td class="px-4 py-3 text-slate-700">{{ row.eselon || '-' }}</td>
          <td class="min-w-[24rem] px-4 py-3 text-slate-700">
            <span class="block">{{ row.unit || '-' }}</span>
            <span v-if="row.satker" class="block text-caption text-slate-500">{{ row.satker }}</span>
          </td>
          <td class="min-w-[18rem] px-4 py-3 text-slate-700">{{ pendidikan(row.pendidikan) || '-' }}</td>
          <td class="min-w-[10rem] px-4 py-3 text-slate-700">{{ row.jenis_pegawai || '-' }}</td>
          <td class="sticky right-0 whitespace-nowrap bg-white px-4 py-3 text-right" :class="{ 'shadow-sticky-end': actionsShadow }">
            <div class="inline-flex items-center gap-1">
              <UiIconButton :icon="Eye" :label="`Lihat laporan ${row.nama}`" :testid="`tukin-lihat-${row.nip}`" @click="emit('action', 'lihat', row)" />
              <UiIconButton
                :icon="Download"
                :label="`Unduh PDF ${row.nama}`"
                :disabled="mengunduh !== null"
                disabled-reason="Tunggu unduhan PDF yang sedang berjalan selesai."
                :testid="`tukin-pdf-${row.nip}`"
                @click="emit('action', 'pdf', row)"
              />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
