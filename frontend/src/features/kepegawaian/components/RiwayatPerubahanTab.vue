<script setup lang="ts">
/**
 * CR-243 — tab "Riwayat Perubahan" di Detail Pegawai (Figma Flow 15 B15-4 `2467:202233`): umpan hanya-baca dari
 * `GET pegawai/{nip}/riwayat-perubahan` (role 1/3 dalam lingkup; tab tampil hanya bila `aksi.lihat_riwayat_perubahan`).
 * Kolom Waktu · Perubahan · Oleh. Nilai pribadi sudah disamarkan server; kolom `hanya_tanda` (NIK, NPWP, BPJS, Taspen,
 * Foto) tampil "… diubah" tanpa nilai; koreksi NIP tampil "NIP dikoreksi" (K-13). Tanpa aksi baris → tanpa ⋮.
 */
import { computed, ref, watch } from 'vue'

import { UiBadge, UiButton, UiCard, UiPagination, UiStateMessage, UiTableSkeleton, tipeStateKegagalan } from '@/shared/ui'
import { formatApiDateTime } from '@/shared/utils/dateTime'

import { describeApiError, type ApiFailure } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import type { PerubahanKolom, RiwayatPerubahanItem, RiwayatPerubahanResponse } from '../types'

const props = defineProps<{ nip: string }>()

const PER_PAGE = 20

const page = ref(1)
const data = ref<RiwayatPerubahanResponse | null>(null)
const memuat = ref(false)
const failure = ref<ApiFailure | null>(null)

let requestId = 0
async function muat(): Promise<void> {
  const current = ++requestId
  memuat.value = true
  failure.value = null
  try {
    const hasil = await pegawaiService.riwayatPerubahan(props.nip, page.value, PER_PAGE)
    if (current !== requestId) return
    data.value = hasil
  } catch (error) {
    if (current !== requestId) return
    failure.value = describeApiError(error)
  } finally {
    if (current === requestId) memuat.value = false
  }
}

watch(() => props.nip, () => {
  page.value = 1
  data.value = null
  void muat()
}, { immediate: true })
watch(page, () => void muat())

const items = computed(() => data.value?.items ?? [])

function teksPerubahan(p: PerubahanKolom): string {
  if (p.kolom === 'nip') return 'NIP dikoreksi'
  if (p.disamarkan && p.lama === null && p.baru === null) return `${p.label} diubah`
  return `${p.label}: ${p.lama ?? '—'} → ${p.baru ?? '—'}`
}

/** Putusan Horii (CR-243 R1): kolom Oleh ikut Figma — PERAN saja; tanpa aktor = "Sistem" (nama dari server). */
const peran = (r: RiwayatPerubahanItem): string => r.pelaku.peran ?? r.pelaku.nama

function teksOleh(r: RiwayatPerubahanItem): string {
  if (r.sumber === 'approval') return `${peran(r)} · via pengajuan${r.id_pengajuan !== null ? ` #${r.id_pengajuan}` : ''}`
  return peran(r)
}

const TH = 'bg-slate-50 px-4 py-3 text-[0.75rem] font-semibold leading-4 text-v5-text-muted'
</script>

<template>
  <UiCard title="Riwayat Perubahan" data-testid="riwayat-perubahan">
    <div v-if="failure" class="rounded-card bg-white" data-testid="riwayat-perubahan-galat">
      <UiStateMessage :type="tipeStateKegagalan(failure.kind)" :title="failure.message">
        <template #actions>
          <UiButton variant="secondary" data-testid="riwayat-perubahan-muat-ulang" @click="muat">Muat Ulang</UiButton>
        </template>
      </UiStateMessage>
    </div>

    <div v-else class="scrollbar-slim overflow-x-auto">
      <table class="tabel-hp w-full min-w-[40rem] border-collapse text-left text-body1" data-testid="riwayat-perubahan-table">
        <thead>
          <tr>
            <th scope="col" :class="[TH, 'w-48']">Waktu</th>
            <th scope="col" :class="TH">Perubahan</th>
            <th scope="col" :class="[TH, 'w-80']">Oleh</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
          <tr v-if="memuat && !data">
            <td colspan="3" class="p-0"><UiTableSkeleton :rows="4" :cols="3" label="Memuat riwayat perubahan" /></td>
          </tr>
          <tr v-else-if="items.length === 0">
            <td colspan="3" class="p-0" data-testid="riwayat-perubahan-kosong">
              <UiStateMessage type="no-data" title="Belum ada riwayat perubahan." />
            </td>
          </tr>
          <tr v-for="r in items" v-else :key="r.id" class="align-top" :data-testid="`riwayat-perubahan-${r.id}`">
            <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ formatApiDateTime(r.waktu) ?? r.waktu }}</td>
            <td class="px-4 py-3 text-slate-700">
              <ul class="space-y-1">
                <li v-for="p in r.perubahan" :key="p.kolom" :data-kolom="p.kolom">{{ teksPerubahan(p) }}</li>
              </ul>
            </td>
            <!-- CR-395 (K-31): flex di HP supaya label mengecil di samping "Oleh:", tidak melewati tepi kartu. -->
            <td class="px-4 py-3 text-slate-700 max-sm:flex max-sm:items-start" data-label="Oleh" data-kolom="oleh">
              <UiBadge v-if="r.sumber === 'langsung'" tone="info" dot wrap>Diubah langsung oleh {{ peran(r) }}</UiBadge>
              <span v-else>{{ teksOleh(r) }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <UiPagination
      v-if="!failure && data && data.total > PER_PAGE"
      v-model:page="page"
      class="mt-4"
      :per-page="PER_PAGE"
      :total="data.total"
      :disabled="memuat"
    />
  </UiCard>
</template>
