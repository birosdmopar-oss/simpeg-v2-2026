<script setup lang="ts">
/**
 * CR-337: pratinjau PDF Struktur Organisasi sebelum diunduh. Saat dibuka, PDF yang sama dengan "Unduh PDF"
 * (`strukturService.pdf`, pilihan + bulan aktif) diambil lalu ditampilkan di iframe lewat object URL `blob:` bertipe
 * `application/pdf` (penampil PDF bawaan peramban; bukan kontrol formulir). Tombol "Unduh PDF" di dialog menyimpan
 * berkas yang sudah diambil (tanpa permintaan kedua). Object URL dicabut saat dialog ditutup / komponen dilepas; respons
 * lama (dialog sudah ditutup atau dibuka ulang) diabaikan lewat token.
 *
 * CR-349 (Figma Flow 43 pratinjau `3248:*`, 6 keadaan): memuat ("Menyiapkan PDF…"), tampil, galat (judul "Gagal
 * menyiapkan PDF" + Muat Ulang), dan setelah diunduh (toast sukses "PDF berhasil diunduh"); tombol Unduh tetap berikon.
 */
import { Download, X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { onBeforeUnmount, ref, watch } from 'vue'

import { UiButton, UiDialogContent, UiDialogRoot, UiNotice, UiSpinner, useToast } from '@/shared/ui'

import { describeApiError } from '../services/apiErrors'
import { simpanBerkas, type BerkasUnduhan } from '../services/berkasUnduhan'
import { strukturService } from '../services/struktur.service'

const props = defineProps<{
  open: boolean
  idUnitSatker: string
  bulan?: string
  /** Judul bagan aktif (mis. nama unit) untuk keterangan dialog. */
  judul?: string
}>()

const emit = defineEmits<{ 'update:open': [value: boolean] }>()
const toast = useToast()

const memuat = ref(false)
const galat = ref('')
const berkas = ref<BerkasUnduhan | null>(null)
const url = ref('')
let token = 0

function lepas(): void {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = ''
  berkas.value = null
}

async function muat(): Promise<void> {
  const saya = ++token
  lepas()
  galat.value = ''
  memuat.value = true
  try {
    const hasil = await strukturService.pdf(props.idUnitSatker, props.bulan || undefined)
    if (saya !== token) return
    berkas.value = hasil
    url.value = URL.createObjectURL(new Blob([hasil.blob], { type: 'application/pdf' }))
  } catch (e) {
    if (saya === token) galat.value = describeApiError(e).message
  } finally {
    if (saya === token) memuat.value = false
  }
}

watch(
  () => props.open,
  (buka) => {
    if (buka) {
      void muat()
    } else {
      token++
      memuat.value = false
      lepas()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  token++
  lepas()
})

function unduh(): void {
  if (!berkas.value) return
  simpanBerkas(berkas.value)
  toast.success(`${berkas.value.nama} tersimpan di perangkat Anda.`, { title: 'PDF berhasil diunduh' })
}
</script>

<template>
  <UiDialogRoot :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/50" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 flex h-[90vh] w-[calc(100%-2rem)] max-w-6xl -translate-x-1/2 -translate-y-1/2 flex-col rounded-2xl bg-white p-6 shadow-panel focus:outline-none"
        data-testid="struktur-pratinjau-dialog"
      >
        <div class="mb-4 flex items-start justify-between gap-4">
          <div class="min-w-0">
            <DialogTitle class="text-h5 font-semibold text-slate-900">Pratinjau PDF Struktur Organisasi</DialogTitle>
            <DialogDescription class="text-sm text-slate-500">
              {{ judul || 'Struktur Organisasi' }} — periksa isi sebelum diunduh.
            </DialogDescription>
          </div>
          <DialogClose class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <div class="min-h-0 flex-1 overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
          <div v-if="memuat" class="flex h-full items-center justify-center gap-3 text-body1 font-semibold text-brand-primary" data-testid="struktur-pratinjau-memuat">
            <UiSpinner size="lg" label="Menyiapkan PDF" />
            <span aria-hidden="true">Menyiapkan PDF…</span>
          </div>
          <div v-else-if="galat" class="p-4">
            <UiNotice tone="danger" title="Gagal menyiapkan PDF" data-testid="struktur-pratinjau-galat">{{ galat }}</UiNotice>
          </div>
          <iframe
            v-else-if="url"
            :src="url"
            title="Pratinjau PDF Struktur Organisasi"
            class="h-full w-full"
            data-testid="struktur-pratinjau-pdf"
          />
        </div>

        <div class="mt-4 flex justify-end gap-2">
          <UiButton v-if="galat" variant="secondary" appearance="soft" data-testid="struktur-pratinjau-ulang" @click="muat">Muat Ulang</UiButton>
          <DialogClose as-child>
            <UiButton variant="secondary" appearance="soft" data-testid="struktur-pratinjau-tutup">Tutup</UiButton>
          </DialogClose>
          <UiButton :disabled="!berkas" data-testid="struktur-pratinjau-unduh" @click="unduh">
            <template #icon-left><Download class="h-4 w-4" aria-hidden="true" /></template>
            Unduh PDF
          </UiButton>
        </div>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
