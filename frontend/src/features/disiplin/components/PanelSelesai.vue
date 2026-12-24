<script setup lang="ts">
/**
 * Kasus selesai (prototipe v31 `stagePanel` closed): "Kasus selesai dan diarsipkan" / "Kasus selesai · keputusan dibatalkan",
 * nomor arsip, penanda itikad buruk (bila ada), riwayat koreksi/pemulihan, dan tombol "Ajukan koreksi/pemulihan" untuk kasus
 * berefektif yang tidak dibatalkan (FD-21, MAKE-516). Dialog mulai koreksi dipegang induk.
 */
import { computed } from 'vue'

import { UiBadge, UiButton, UiNotice } from '@/shared/ui'

import { OPSI_HASIL_KOREKSI } from '../constants'
import { formatTanggal, formatWaktu } from '../kasus'
import type { DetailKasus } from '../types'

const props = defineProps<{ detail: DetailKasus; bolehKoreksi: boolean }>()
const emit = defineEmits<{ koreksi: [] }>()

const kasus = computed(() => props.detail.kasus)
const efektif = computed(() => props.detail.isian?.penyampaian?.tgl_efektif ?? null)
const riwayat = computed(() => props.detail.isian?.koreksi_riwayat ?? [])
const labelHasil = (h: string | null) => OPSI_HASIL_KOREKSI.find((o) => o.value === h)?.label ?? '—'
</script>

<template>
  <section class="flex flex-col gap-4 rounded-lg border border-slate-200 bg-white p-5" aria-labelledby="disiplin-selesai-judul" data-testid="disiplin-panel-selesai">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h2 id="disiplin-selesai-judul" class="text-base font-semibold text-slate-900">
        {{ kasus.dibatalkan ? 'Kasus selesai · keputusan dibatalkan' : 'Kasus selesai dan diarsipkan' }}
      </h2>
      <UiBadge :tone="kasus.dibatalkan ? 'warning' : 'success'">{{ kasus.dibatalkan ? 'Selesai · dibatalkan' : 'Selesai' }}</UiBadge>
    </div>
    <dl class="grid gap-3 text-sm sm:grid-cols-3">
      <div>
        <dt class="text-xs text-slate-500">Nomor arsip</dt>
        <dd class="font-medium text-slate-900" data-testid="disiplin-nomor-arsip">{{ kasus.nomor_arsip ?? '—' }}</dd>
      </div>
      <div>
        <dt class="text-xs text-slate-500">Tanggal efektif</dt>
        <dd class="text-slate-900">{{ formatTanggal(efektif) }}</dd>
      </div>
      <div>
        <dt class="text-xs text-slate-500">Ditutup</dt>
        <dd class="text-slate-900">{{ formatWaktu(detail.isian?.penutupan?.ditutup_pada) }}</dd>
      </div>
    </dl>
    <UiNotice v-if="kasus.itikad_buruk" tone="warning" data-testid="disiplin-selesai-itikad">
      Laporan dinilai beritikad buruk: {{ kasus.itikad_buruk_catatan ?? '—' }}. Tindak lanjut terhadap pelapor diproses sesuai ketentuan (SK
      Sesmen 116/2026 Lampiran huruf C angka 4 huruf d dan f).
    </UiNotice>
    <div v-if="riwayat.length > 0" data-testid="disiplin-selesai-riwayat-koreksi">
      <p class="mb-1 text-sm font-medium text-slate-900">Riwayat koreksi/pemulihan</p>
      <ul class="flex flex-col gap-1 text-sm text-slate-700">
        <li v-for="r in riwayat" :key="r.id">
          {{ r.dasar ?? '—' }} · {{ labelHasil(r.hasil) }} ·
          {{ r.dibatalkan_pada ? `dibatalkan ${formatWaktu(r.dibatalkan_pada)}` : `selesai ${formatWaktu(r.selesai_pada)}` }}
        </li>
      </ul>
    </div>
    <div v-if="bolehKoreksi">
      <UiButton variant="secondary" appearance="outline" data-testid="disiplin-ajukan-koreksi" @click="emit('koreksi')">Ajukan koreksi/pemulihan</UiButton>
    </div>
  </section>
</template>
