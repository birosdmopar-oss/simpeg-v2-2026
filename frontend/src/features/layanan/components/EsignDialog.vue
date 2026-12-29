<script setup lang="ts">
/**
 * Dialog tanda tangan elektronik surat cuti (PRD Fase 4 §6.5 C-05; F6-18 K1 keputusan Horii 03-11-2026): passphrase
 * diketik penanda tangan (PyB) sendiri sesudah persetujuan tersimpan. Passphrase HANYA hidup di
 * variabel lokal dialog ini: tidak masuk store, storage, URL, atau log; dikosongkan segera setelah dikirim, saat dialog
 * ditutup, dan saat komponen dilepas. Input bertipe password (komponen `UiTextField`), tanpa isi-otomatis browser.
 * Galat server per kolom (`errors.passphrase`, `errors.nip`, `errors.status`) diteruskan pemanggil lewat `errors`/`umum`.
 * Pemanggil menutup dialog setelah request berhasil (pola ApprovalDialog).
 * `atasNama` (Q6-40, MAKE-075): Super Admin menandatangani atas nama pejabat (nama di `atasNama`) dengan passphrase pejabat;
 * menutup dialog = surat terbit tanpa TTE (ikut legacy).
 *
 * CR-250 (V5 Fase 4, Figma Flow 22 E-01/E-02/E-03/E-06): tampilan V5 seperti `ApprovalDialog` (overlay blur, ikon dalam
 * lingkaran, judul + deskripsi rata tengah, input V5, tombol pill). Visual saja: teks ikut main (D-11), TANPA tombol
 * tampilkan passphrase, passphrase tetap dikosongkan sesudah kirim/galat/tutup (c-12), galat `nip`/`status`/umum
 * (termasuk 429 percobaan habis dari server) memakai `UiNotice appearance="v5"`. API prop/emit dan testid tidak berubah.
 */
import { FileSignature } from 'lucide-vue-next'
import { DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { onBeforeUnmount, ref, watch } from 'vue'

import { UiNotice, UiSpinner, UiTextField } from '@/shared/ui'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = withDefaults(
  defineProps<{ open: boolean; subject?: string; loading?: boolean; errors?: Record<string, string>; umum?: string; atasNama?: string }>(),
  { subject: '', loading: false, errors: () => ({}), umum: '', atasNama: '' },
)

const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [passphrase: string] }>()

const akar = ref<InstanceType<typeof UiDialogRoot> | null>(null)
const passphrase = ref('')
const kosongError = ref('')
/** Naik setiap pembersihan: input dipasang ulang sehingga nilai asli di elemen DOM ikut hilang, bukan hanya state. */
const kunciInput = ref(0)

function bersihkan(): void {
  passphrase.value = ''
  kosongError.value = ''
  kunciInput.value++
  // CR-295: passphrase sudah dikosongkan → tidak ada isian yang bisa hilang; penanda "terisi" dimulai lagi.
  akar.value?.bersihkan()
}

watch(
  () => props.open,
  () => bersihkan(),
)
onBeforeUnmount(bersihkan)

function submit(): void {
  if (props.loading) return
  if (passphrase.value.trim() === '') {
    kosongError.value = 'Passphrase wajib diisi.'
    return
  }
  const nilai = passphrase.value
  bersihkan()
  emit('confirm', nilai)
}

const TOMBOL =
  'inline-flex h-[2.375rem] w-full min-w-0 shrink-0 items-center justify-center gap-2 rounded-full px-5 sm:w-auto sm:flex-1 text-[0.875rem] font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60'

function tutup(): void {
  if (!props.loading) emit('update:open', false)
}
</script>

<template>
  <UiDialogRoot ref="akar" v-slot="{ tutup: mintaTutup }" :tahan="loading" :open="open" @update:open="(v) => (v ? emit('update:open', true) : tutup())">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] max-w-[27.5rem] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-testid="esign-dialog"
      >
        <span class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-full bg-brand-secondary text-brand-primary" aria-hidden="true" data-ui="esign-icon">
          <FileSignature class="h-6 w-6" />
        </span>
        <div class="text-center">
          <DialogTitle class="text-[1.25rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ atasNama ? 'Tanda tangani atas nama' : 'Tanda tangani' }}{{ subject ? ` ${subject}` : '' }}</DialogTitle>
          <DialogDescription v-if="atasNama" class="mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary" data-testid="esign-atas-nama">
            Persetujuan atas nama sudah tersimpan. Masukkan passphrase sertifikat elektronik {{ atasNama }} untuk menandatangani surat cuti atas nama pejabat tersebut; passphrase tidak disimpan. Tutup dialog bila surat diterbitkan tanpa tanda tangan elektronik; Anda dapat mengulang dari menu ⋮ "Tanda tangani atas nama".
          </DialogDescription>
          <DialogDescription v-else class="mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">
            Persetujuan Anda sudah tersimpan. Masukkan passphrase sertifikat elektronik Anda untuk menandatangani surat cuti; passphrase tidak disimpan. Bila gagal, Anda dapat mengulang dari menu ⋮ "Tanda tangani".
          </DialogDescription>
        </div>

        <form novalidate autocomplete="off" class="mt-4 text-left" @submit.prevent="submit">
          <UiTextField
            :key="kunciInput"
            v-model="passphrase"
            type="password"
            appearance="v5"
            label="Passphrase"
            required
            autocomplete="off"
            :state="kosongError || errors.passphrase ? 'error' : 'default'"
            :help-text="kosongError || errors.passphrase"
            data-testid="esign-passphrase"
          />
          <div v-if="errors.nip || errors.status || umum" class="mt-3 space-y-2">
            <UiNotice v-if="errors.nip" appearance="v5" tone="danger" data-testid="esign-error-nip">{{ errors.nip }}</UiNotice>
            <UiNotice v-if="errors.status" appearance="v5" tone="danger" data-testid="esign-error-status">{{ errors.status }}</UiNotice>
            <UiNotice v-if="umum" appearance="v5" tone="danger" data-testid="esign-error">{{ umum }}</UiNotice>
          </div>

          <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row">
            <button type="button" :class="[TOMBOL, 'bg-v5-disabled text-v5-text hover:bg-v5-secondary-hover']" :disabled="loading" @click="mintaTutup">Batal</button>
            <button
              type="submit"
              :class="[TOMBOL, 'bg-brand-primary text-white shadow-v5-button hover:bg-brand-primary-hover active:bg-brand-primary-pressed']"
              :disabled="loading"
              :aria-busy="loading || undefined"
              data-testid="esign-confirm"
            >
              <UiSpinner v-if="loading" size="sm" tone="current" decorative />
              Tanda tangani
            </button>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
