<script setup lang="ts">
/**
 * CR-370 (Figma Flow 41, sisi admin): kartu identitas pegawai di atas folder arsipnya, untuk role 1/3/4/5. Nama dan NIP
 * berasal dari respons arsip; jabatan, satuan kerja, pangkat, dan status pegawai dari `GET pegawai/{nip}` yang sudah ada.
 * Galat memuat rincian tidak menahan arsip: kartu tetap tampil dengan nama dan NIP saja.
 */
import { computed, ref, watch } from 'vue'

import { UiAvatar, UiCard, UiSkeleton } from '@/shared/ui'

import { pegawaiService } from '../../services/pegawai.service'
import type { PegawaiDetail } from '../../types'

const props = defineProps<{ nip: string; nama: string }>()

const detail = ref<PegawaiDetail | null>(null)
const memuat = ref(false)

let permintaan = 0
async function muat(): Promise<void> {
  const ini = ++permintaan
  detail.value = null
  memuat.value = true
  try {
    const hasil = await pegawaiService.detail(props.nip)
    if (ini === permintaan) detail.value = hasil
  } catch {
    // Rincian hanya pelengkap: arsip tetap bisa dipakai tanpa jabatan/pangkat.
  } finally {
    if (ini === permintaan) memuat.value = false
  }
}
watch(() => props.nip, () => void muat(), { immediate: true })

const rincian = computed(() => {
  const d = detail.value
  const pangkat = [d?.pangkat_aktif?.pangkat, d?.pangkat_aktif?.gol_ruang].filter(Boolean).join(', ')
  return [
    { label: 'Jabatan', isi: d?.jabatan_aktif?.jabatan || d?.jabatan_aktif?.jabatan_lain || '—' },
    { label: 'Satuan Kerja', isi: d?.jabatan_aktif?.satker || '—' },
    { label: 'Pangkat / Golongan', isi: pangkat || '—' },
    { label: 'Status Pegawai', isi: d?.jenis_pegawai || '—' },
  ]
})
</script>

<template>
  <UiCard glass data-testid="arsip-identitas" :aria-busy="memuat">
    <div class="flex items-center gap-4">
      <UiAvatar :name="nama" size="lg" alt="" />
      <div class="min-w-0">
        <p class="break-words text-[1.125rem] font-semibold leading-7 tracking-[-0.2px] text-v5-text" data-testid="arsip-pegawai-nama">{{ nama }}</p>
        <p class="text-[0.8125rem] leading-5 text-v5-text-secondary">NIP {{ nip }}</p>
      </div>
    </div>
    <dl v-if="memuat || detail" class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 border-t border-v5-border-subtle pt-4 sm:grid-cols-2 lg:grid-cols-4" data-testid="arsip-identitas-rincian">
      <div v-for="r in rincian" :key="r.label" class="min-w-0">
        <dt class="text-[0.75rem] leading-5 text-v5-text-muted">{{ r.label }}</dt>
        <dd class="break-words text-[0.8125rem] font-medium leading-5 text-v5-text"><UiSkeleton v-if="memuat" width="70%" /><template v-else>{{ r.isi }}</template></dd>
      </div>
    </dl>
  </UiCard>
</template>
