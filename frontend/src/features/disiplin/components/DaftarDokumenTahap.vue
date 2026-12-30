<script setup lang="ts">
/**
 * Dokumen wajib/opsional tahap berjalan (prototipe v28 `docList`): status unggah per jenis dokumen, tanda "Wajib" dari
 * `kelengkapan.kurang.dokumen`, dan aksi cepat tombol ikon (AGENTS.md §1: Unggah/Ganti versi + Unduh, tidak destruktif).
 */
import { Download, Upload } from 'lucide-vue-next'

import { UiBadge, UiIconButton } from '@/shared/ui'

import { useUnduhDokumen } from '../composables/useUnduhDokumen'
import { formatUkuran, formatWaktu } from '../kasus'
import type { BarisDokumen } from '../types'

const props = defineProps<{
  idKasus: number
  baris: BarisDokumen[]
  /** Kode dokumen yang masih kurang (wajib, belum ada). */
  kurang: string[]
  bolehUnggah: boolean
}>()

const emit = defineEmits<{ unggah: [baris: BarisDokumen] }>()

const { mengunduh, unduh } = useUnduhDokumen(() => props.idKasus)
</script>

<template>
  <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200" data-testid="disiplin-dok-tahap">
    <li v-if="baris.length === 0" class="px-4 py-3 text-sm text-slate-500">Tidak ada dokumen untuk tahap ini.</li>
    <li v-for="b in baris" :key="b.kode" class="flex flex-wrap items-center gap-3 px-4 py-3" :data-testid="`disiplin-dok-${b.kode}`">
      <div class="min-w-0 flex-1">
        <p class="text-sm font-medium text-slate-900">
          {{ b.kode }} · {{ b.nama }}
          <UiBadge v-if="kurang.includes(b.kode)" tone="warning" size="sm" class="ml-1">Wajib</UiBadge>
        </p>
        <p v-if="b.catatan" class="text-xs text-slate-500">{{ b.catatan }}</p>
        <p v-if="b.galat" class="text-xs font-medium text-red-700" role="alert" :data-testid="`disiplin-dok-galat-${b.kode}`">{{ b.galat }}</p>
        <p v-if="b.aktif" class="text-xs text-slate-500">
          v{{ b.aktif.versi }} · {{ b.aktif.nama_berkas }} · {{ formatUkuran(b.aktif.ukuran) }} · {{ formatWaktu(b.aktif.dibuat_pada) }}
        </p>
        <p v-else class="text-xs text-slate-500">Belum diunggah</p>
      </div>
      <div class="flex items-center gap-1">
        <UiIconButton
          v-if="bolehUnggah"
          :icon="Upload"
          :label="b.aktif ? `Ganti versi ${b.kode}` : `Unggah ${b.kode}`"
          :testid="`disiplin-dok-unggah-${b.kode}`"
          @click="emit('unggah', b)"
        />
        <UiIconButton
          v-if="b.aktif"
          :icon="Download"
          :label="`Unduh ${b.kode}`"
          :disabled="mengunduh !== null"
          disabled-reason="Sedang mengunduh"
          :testid="`disiplin-dok-unduh-${b.kode}`"
          @click="b.aktif && unduh(b.aktif)"
        />
      </div>
    </li>
  </ul>
</template>
