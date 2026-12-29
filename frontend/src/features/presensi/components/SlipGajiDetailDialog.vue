<script setup lang="ts">
/**
 * Modal "Rincian Komponen Slip Gaji" admin [K `admin_list.php:436-506`]: identitas (Nama, NIP, Pangkat, Jabatan,
 * Periode, Satker/Unit, status dibuka, IP akses), seluruh kolom GPP dan TK apa adanya (termasuk Pajak & Tunjangan
 * Pajak — CR-067 hanya mengubah slip pegawai), lalu uang makan dan total. Membuka rincian tidak mengubah status slip
 * (server). "Cetak PDF" memakai PDF admin (tanpa gerbang, tanpa ubah status).
 */
import { Printer, X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'

import { UiBadge, UiButton, UiNotice, UiContentSkeleton } from '@/shared/ui'

import { formatRupiah } from '../services/slipGaji.service'
import { labelPeriode } from '../services/slipGajiAdmin.service'
import { KOLOM_GPP, KOLOM_TK, LABEL_KOLOM, type SlipAdmin } from '../types'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

defineProps<{ open: boolean; slip: SlipAdmin | null; memuat?: boolean; error?: string; mencetak?: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; cetak: [] }>()
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <!-- CR-275: kulit modal V5 (backdrop terang ber-blur, radius dan bayangan V5); struktur dan isi tidak berubah. -->
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="scrollbar-slim fixed left-1/2 top-1/2 z-50 max-h-[calc(100vh-2rem)] w-[calc(100%-2rem)] max-w-3xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-testid="slip-detail-dialog"
      >
        <div class="mb-4 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Rincian Komponen Slip Gaji</DialogTitle>
            <DialogDescription class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">Melihat rincian tidak mengubah status slip.</DialogDescription>
          </div>
          <DialogClose class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <UiContentSkeleton v-if="memuat" varian="detail" label="Memuat rincian" class="py-8" />
        <UiNotice v-else-if="error" appearance="v5" tone="danger" data-testid="slip-detail-error">{{ error }}</UiNotice>

        <template v-else-if="slip">
          <!-- CR-204 (permintaan Horii 02-12): lajur grid minmax(0,1fr) + baris/dd min-w-0 sehingga isi panjang (badge status,
               Satker/Unit, Jabatan) membungkus di dalam kotak, tidak menimpa lajur sebelah. Di < sm label di atas nilai
               sehingga nilai (mis. NIP 18 digit) mendapat lebar penuh kotak dan tidak terpotong di tengah angka. -->
          <dl class="grid grid-cols-1 gap-x-6 gap-y-2 rounded-v5-lg border border-v5-border-subtle bg-white p-4 text-body2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:gap-y-1" data-testid="slip-detail-identitas">
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">Nama</dt><dd class="min-w-0 break-words font-semibold text-slate-900">{{ slip.pegawai.nama ?? '-' }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">Periode</dt><dd class="min-w-0 break-words font-semibold text-slate-900">{{ slip.label || labelPeriode(slip.periode) }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">NIP</dt><dd class="min-w-0 font-semibold tabular-nums text-slate-900">{{ slip.nip }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">Satker/Unit</dt><dd class="min-w-0 break-words text-slate-800">{{ slip.pegawai.satker !== '-' ? slip.pegawai.satker : slip.pegawai.unit }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">Pangkat/Gol</dt><dd class="min-w-0 break-words text-slate-800">{{ slip.pegawai.pangkat }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2">
              <dt class="shrink-0 text-slate-500 sm:w-28">Status Slip</dt>
              <dd class="flex min-w-0 flex-wrap items-start" data-testid="slip-detail-status">
                <UiBadge v-if="slip.dibuka" tone="success" size="sm" wrap>Sudah Dibuka ({{ slip.viewed_at_wib ?? '-' }})</UiBadge>
                <UiBadge v-else tone="warning" size="sm">Belum Dibuka</UiBadge>
              </dd>
            </div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">Jabatan</dt><dd class="min-w-0 break-words text-slate-800">{{ slip.pegawai.jabatan }}</dd></div>
            <div class="flex min-w-0 flex-col sm:flex-row sm:gap-2"><dt class="shrink-0 text-slate-500 sm:w-28">IP Akses</dt><dd class="min-w-0 break-words tabular-nums text-slate-800">{{ slip.viewed_ip ?? '-' }}</dd></div>
          </dl>

          <div class="mt-4 grid grid-cols-1 gap-6 md:grid-cols-2">
            <section aria-labelledby="slip-detail-gpp">
              <h3 id="slip-detail-gpp" class="mb-1 border-b border-slate-200 pb-1 text-caption font-semibold uppercase tracking-wide text-brand-primary">GPP</h3>
              <div v-for="k in KOLOM_GPP" :key="k" class="flex justify-between gap-3 py-0.5 text-body2" :data-testid="`slip-detail-${k}`">
                <span class="text-slate-700">{{ LABEL_KOLOM[k] }}</span>
                <span class="whitespace-nowrap tabular-nums text-slate-900">{{ formatRupiah(slip.rincian[k] ?? '0.00') }}</span>
              </div>
            </section>
            <div>
              <section aria-labelledby="slip-detail-tk">
                <h3 id="slip-detail-tk" class="mb-1 border-b border-slate-200 pb-1 text-caption font-semibold uppercase tracking-wide text-success-strong">TK</h3>
                <div v-for="k in KOLOM_TK" :key="k" class="flex justify-between gap-3 py-0.5 text-body2" :data-testid="`slip-detail-${k}`">
                  <span class="text-slate-700">{{ LABEL_KOLOM[k] }}</span>
                  <span class="whitespace-nowrap tabular-nums text-slate-900">{{ formatRupiah(slip.rincian[k] ?? '0.00') }}</span>
                </div>
              </section>
              <section class="mt-4" aria-labelledby="slip-detail-ringkasan">
                <h3 id="slip-detail-ringkasan" class="mb-1 border-b border-slate-200 pb-1 text-caption font-semibold uppercase tracking-wide text-slate-700">Ringkasan</h3>
                <div class="flex justify-between gap-3 py-0.5 text-body2" data-testid="slip-detail-uang-makan">
                  <span class="text-slate-700">
                    Uang Makan<template v-if="slip.uang_makan.periode_kehadiran"> (presensi {{ labelPeriode(slip.uang_makan.periode_kehadiran) }}, {{ slip.uang_makan.hari ?? 0 }} hari)</template>
                  </span>
                  <span class="whitespace-nowrap tabular-nums text-slate-900">{{ formatRupiah(slip.ringkasan.uang_makan) }}</span>
                </div>
                <div class="mt-1 flex justify-between gap-3 rounded-lg bg-success-soft px-2 py-1.5 text-body2 font-semibold text-slate-900" data-testid="slip-detail-total">
                  <span>Total Penghasilan (Bersih GPP + Bersih TK + Uang Makan)</span>
                  <span class="whitespace-nowrap tabular-nums">{{ formatRupiah(slip.ringkasan.total_penghasilan) }}</span>
                </div>
              </section>
            </div>
          </div>
        </template>

        <div class="mt-6 flex flex-wrap justify-end gap-2">
          <UiButton variant="secondary" appearance="v5" @click="mintaTutup">Tutup</UiButton>
          <UiButton v-if="slip?.aksi.cetak" :loading="mencetak" data-testid="slip-detail-cetak" @click="emit('cetak')">
            <Printer class="h-4 w-4" aria-hidden="true" /> Cetak PDF
          </UiButton>
        </div>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
