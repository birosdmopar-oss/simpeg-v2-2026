<script setup lang="ts">
/** Kartu ringkas kasus (prototipe v28 `vDetail` kv): nomor, status, tahap, tenggat, terlapor, sumber. DTO K terbatas → "—". */
import { computed } from 'vue'

import { UiBadge, UiCard } from '@/shared/ui'

import { LABEL_KEADAAN, LABEL_PELAPOR, NAMA_TAHAP } from '../constants'
import { formatTanggal, statusKepegawaian, teksTenggat } from '../kasus'
import type { Kasus, ReferensiDisiplin } from '../types'

const props = defineProps<{ kasus: Kasus; referensi: ReferensiDisiplin | null }>()

const sumber = computed(() => props.referensi?.sumber.find((s) => s.kode === props.kasus.sumber)?.label ?? null)
const tenggat = computed(() => (props.kasus.keadaan === 'berjalan' ? teksTenggat(props.kasus.batas_tahap, props.kasus.lewat_hari, props.kasus.sisa_hari_kerja, props.kasus.menunggu_putusan) : '—'))

const baris = computed(() =>
  [
    ['Terlapor', `${props.kasus.terlapor.nama} · ${props.kasus.terlapor.nip}`],
    ['Jabatan', props.kasus.terlapor.jabatan],
    ['Unit kerja', [props.kasus.terlapor.unit, props.kasus.terlapor.satker].filter(Boolean).join(' · ') || null],
    // CR-262: status kepegawaian, pangkat/golongan, dan atasan langsung dari snapshot terlapor (prototipe `empCard`).
    ['Status kepegawaian', statusKepegawaian(props.kasus.terlapor)],
    ['Pangkat/golongan', props.kasus.terlapor.pangkat_gol],
    ['Atasan langsung', props.kasus.terlapor.nama_atasan],
    ['Tahap', `${props.kasus.tahap} · ${NAMA_TAHAP[props.kasus.tahap] ?? ''}`],
    ['Tenggat tahap', tenggat.value],
    ['Sumber', sumber.value],
    ['Informasi diterima', props.kasus.tgl_diterima ? formatTanggal(props.kasus.tgl_diterima) : null],
    ['Pelapor', props.kasus.pelapor_jenis ? LABEL_PELAPOR[props.kasus.pelapor_jenis] : null],
    ['Nomor arsip', props.kasus.nomor_arsip],
  ].filter(([, nilai], i) => i < 8 || nilai !== null && nilai !== undefined) as [string, string | null][],
)
</script>

<template>
  <UiCard data-testid="disiplin-kartu">
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <h2 class="text-lg font-semibold text-slate-900">{{ kasus.nomor }}</h2>
      <UiBadge :tone="kasus.keadaan === 'berjalan' ? 'info' : kasus.keadaan === 'selesai' ? 'success' : 'neutral'" data-testid="disiplin-kartu-keadaan">
        {{ LABEL_KEADAAN[kasus.keadaan] }}
      </UiBadge>
      <UiBadge v-if="kasus.lewat_hari && kasus.lewat_hari > 0 && kasus.keadaan === 'berjalan'" tone="danger">Lewat tenggat</UiBadge>
      <UiBadge v-if="kasus.dibatalkan" tone="warning">Dibatalkan</UiBadge>
    </div>
    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="[label, nilai] in baris" :key="label">
        <dt class="text-xs text-slate-500">{{ label }}</dt>
        <dd class="text-slate-900">{{ nilai || '—' }}</dd>
      </div>
    </dl>
    <div v-if="kasus.uraian" class="mt-4 text-sm">
      <p class="text-xs text-slate-500">Uraian singkat</p>
      <p class="whitespace-pre-line text-slate-900">{{ kasus.uraian }}</p>
    </div>
  </UiCard>
</template>
