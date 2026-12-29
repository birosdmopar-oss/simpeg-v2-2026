<script setup lang="ts">
/**
 * Dialog "Ubah Nama Arsip" (F-10 Tahap 2, MAKE-096; PRD §6.1, AC2-08): satu isian (kolom `tag`), wajib diisi, 1..255
 * karakter sesudah dipangkas. Sanitasi tag HTML dilakukan server; nama selalu ditampilkan sebagai teks. Memanggil
 * `PATCH pegawai/{nip}/arsip/berkas/{id}`; galat 422 `errors.tag` tampil di isian, 403/404 sebagai pesan di dialog. Dialog
 * tidak bisa ditutup selama proses.
 */
import { Save, X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { ref, watch } from 'vue'

import { UiButton, UiNotice, UiTextField } from '@/shared/ui'

import { urainGalatAksi } from '../../arsip.galat'
import type { ArsipBerkas } from '../../arsip.types'
import { arsipService } from '../../services/arsip.service'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const NAMA_ARSIP_MAKS = 255

const props = defineProps<{ open: boolean; nip: string; item: ArsipBerkas | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; done: [pesan: string]; basi: [] }>()

const nama = ref('')
const busy = ref(false)
const galatKolom = ref('')
const galatUmum = ref('')

watch(
  () => [props.open, props.item?.id_attachment] as const,
  ([terbuka]) => {
    if (!terbuka) return
    nama.value = props.item?.tag?.trim() ? props.item.tag : (props.item?.nama_arsip ?? '')
    galatKolom.value = ''
    galatUmum.value = ''
  },
  { immediate: true },
)

watch(nama, () => (galatKolom.value = ''), { flush: 'sync' })

async function simpan(): Promise<void> {
  const item = props.item
  if (!item || busy.value) return
  const bersih = nama.value.trim()
  galatUmum.value = ''
  if (bersih === '') {
    galatKolom.value = 'Nama arsip wajib diisi.'
    return
  }
  if ([...bersih].length > NAMA_ARSIP_MAKS) {
    galatKolom.value = `Nama arsip maksimal ${NAMA_ARSIP_MAKS} karakter.`
    return
  }
  galatKolom.value = ''
  busy.value = true
  try {
    await arsipService.ubahNama(props.nip, item.id_attachment, bersih)
    emit('update:open', false)
    emit('done', 'Nama arsip diubah.')
  } catch (error) {
    const galat = urainGalatAksi(error, ['tag'])
    galatKolom.value = galat.kolom.tag ?? ''
    galatUmum.value = galat.kolom.tag ? '' : galat.umum
    if (galat.basi) emit('basi')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="busy" :open="open" @update:open="(v) => !busy && emit('update:open', v)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-testid="arsip-edit-dialog"
      >
        <div class="mb-4 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Ubah Nama Arsip</DialogTitle>
            <DialogDescription class="text-[0.8125rem] leading-5 text-v5-text-muted">{{ item?.jenis_riwayat }}</DialogDescription>
          </div>
          <DialogClose :disabled="busy" class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-[rgb(29_29_31/0.05)] hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:opacity-50" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <form novalidate @submit.prevent="simpan">
          <UiTextField
            v-model="nama"
            label="Nama Arsip"
            required
            :max-chars="NAMA_ARSIP_MAKS"
            autocomplete="off"
            :disabled="busy"
            :state="galatKolom ? 'error' : 'default'"
            :help-text="galatKolom || `Wajib diisi, maksimal ${NAMA_ARSIP_MAKS} karakter.`"
            data-testid="arsip-edit-nama"
          />
          <UiNotice v-if="galatUmum" tone="danger" class="mt-3" data-testid="arsip-edit-galat">{{ galatUmum }}</UiNotice>
          <div class="-mx-6 -mb-6 mt-6 flex justify-end gap-2 border-t border-v5-border-subtle px-6 py-4">
            <UiButton variant="secondary" :disabled="busy" @click="mintaTutup">Batal</UiButton>
            <UiButton type="submit" :loading="busy" data-testid="arsip-edit-simpan">
              <template #icon-left><Save class="h-4 w-4" aria-hidden="true" /></template>
              Simpan
            </UiButton>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
