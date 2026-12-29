<script setup lang="ts">
/**
 * Pengingat cuti (PRD §6.4.7): daftar pengajuan yang menunggu persetujuan pemanggil dan belum ditunda
 * (`GET cuti/pengingat`). Tiap baris: "Proses" (buka detail) dan "Tunda" (hanya bila `aksi.tunda` dari server).
 * Tombol di dalam dialog (bukan baris tabel), jadi bukan menu ⋮. Pemanggil menutup/menyaring daftar setelah Tunda.
 * CR-305: tombol "Lihat di Monitoring" (`monitoring`) membuka tab Monitoring halaman Cuti dengan filter "Perlu tindakan saya".
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'

import { UiButton, UiNotice } from '@/shared/ui'

import type { CutiItem } from '../types'

import StatusLayananBadge from './StatusLayananBadge.vue'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

withDefaults(defineProps<{ open: boolean; items: CutiItem[]; busyId?: number | null; error?: string }>(), { busyId: null, error: '' })

const emit = defineEmits<{ 'update:open': [value: boolean]; proses: [row: CutiItem]; tunda: [row: CutiItem]; monitoring: [] }>()

const periode = (r: CutiItem): string => (r.tgl_mulai === r.tgl_akhir ? tgl(r.tgl_mulai) : `${tgl(r.tgl_mulai)} s.d. ${tgl(r.tgl_akhir)}`)
</script>

<template>
  <UiDialogRoot :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-white/20 backdrop-blur-sm" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 flex max-h-[90vh] w-[calc(100%-2rem)] max-w-[45rem] -translate-x-1/2 -translate-y-1/2 flex-col gap-4 overflow-hidden rounded-v5-xl border border-white/75 bg-white/95 p-5 shadow-v5-glass-thick focus:outline-none sm:p-8"
        data-testid="pengingat-cuti-dialog"
      >
        <header class="flex items-center justify-between gap-4">
          <DialogTitle class="text-2xl font-semibold text-v5-text">Pengingat Persetujuan Cuti</DialogTitle>
          <DialogClose
            class="-mr-2 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-v5-blue"
            aria-label="Tutup"
          >
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </header>

        <div class="min-h-0 space-y-4 overflow-y-auto">
          <DialogDescription as-child>
            <UiNotice appearance="v5" tone="info" :title="`Ada ${items.length} pengajuan cuti yang menunggu persetujuan Anda.`">
              Tunda untuk menyembunyikan pengingat sampai Anda login lagi.
            </UiNotice>
          </DialogDescription>

          <UiNotice v-if="error" appearance="v5" tone="danger" data-testid="pengingat-error">{{ error }}</UiNotice>

          <ul class="space-y-3" data-testid="pengingat-list">
            <li
              v-for="row in items"
              :key="row.id"
              class="flex flex-wrap items-center gap-3 rounded-xl border border-v5-border-subtle bg-white p-4"
              :data-testid="`pengingat-row-${row.id}`"
            >
              <div class="min-w-0 basis-full break-words sm:flex-1">
                <span class="block text-sm font-medium text-v5-text">{{ row.nama }}</span>
                <span class="mt-1 block text-body2 text-v5-text-secondary">{{ row.nama_jenis_cuti }} · {{ periode(row) }} · {{ row.lama_cuti }} hari</span>
              </div>
              <StatusLayananBadge :label="row.label_status" :nada="row.nada_status" />
              <UiButton appearance="v5" :data-testid="`pengingat-proses-${row.id}`" @click="emit('proses', row)">Proses</UiButton>
              <UiButton
                v-if="row.aksi.tunda"
                appearance="v5"
                variant="secondary"
                :loading="busyId === row.id"
                :data-testid="`pengingat-tunda-${row.id}`"
                @click="emit('tunda', row)"
              >
                Tunda
              </UiButton>
            </li>
          </ul>
        </div>

        <footer class="flex justify-end">
          <UiButton appearance="v5" variant="secondary" data-testid="pengingat-monitoring" @click="emit('monitoring')">Lihat di Monitoring</UiButton>
        </footer>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
