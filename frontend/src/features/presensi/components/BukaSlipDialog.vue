<script setup lang="ts">
/**
 * Modal konfirmasi buka slip [K `list.php:270-290`]: slip hanya dapat dibuka satu kali; tombol "Lanjutkan" aktif setelah
 * centang persetujuan. Dialog tidak bisa ditutup selama proses buka berjalan.
 * CR-274: tampilan modal V5 (Figma Fase 5 B-01 "Dialog Buka Slip") — backdrop terang ber-blur, radius V5, footer bergaris
 * dengan Batal abu + Lanjutkan navy; isi dan aturan tidak berubah.
 */
import { X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { ref, watch } from 'vue'

import { UiButton, UiCheckbox, UiNotice } from '@/shared/ui'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = defineProps<{ open: boolean; label: string; busy?: boolean; error?: string }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [] }>()

const setuju = ref(false)

watch(
  () => props.open,
  (open) => {
    if (open) setuju.value = false
  },
)
</script>

<template>
  <!-- CR-295 lanjutan (putusan Horii 15-12): centang persetujuan bukan isian formulir → tutup tanpa konfirmasi. -->
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="busy" :dirty="false" :open="open" @update:open="(v) => !busy && emit('update:open', v)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="scrollbar-slim fixed left-1/2 top-1/2 z-50 max-h-[calc(100vh-2rem)] w-[calc(100%-2rem)] max-w-[40rem] -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white shadow-v5-glass-thick focus:outline-none"
        data-testid="buka-slip-dialog"
      >
        <div class="flex items-start justify-between gap-4 px-6 pb-4 pt-6">
          <div>
            <p class="text-[0.6875rem] font-semibold uppercase leading-4 tracking-wide text-warning-strong">Perhatian Penting</p>
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Slip gaji hanya dapat dibuka satu kali</DialogTitle>
            <DialogDescription class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">Periode {{ label }}</DialogDescription>
          </div>
          <DialogClose :disabled="busy" class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text disabled:opacity-50" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <div class="px-6 pb-5">
          <p class="text-[0.875rem] leading-[1.375rem] text-v5-text">
            Setelah Anda memilih <strong>Lanjutkan</strong>, sistem mencatat bahwa slip ini telah diakses dan tidak dapat dibuka
            kembali tanpa bantuan Admin SIMPEG.
          </p>
          <ul class="mt-3 list-disc space-y-1 pl-5 text-[0.875rem] leading-[1.375rem] text-v5-text">
            <li>Segera unduh slip dengan tombol <strong>Cetak PDF</strong> setelah slip ditampilkan.</li>
            <li>Jangan menutup atau memuat ulang halaman sebelum slip selesai diunduh.</li>
          </ul>

          <UiNotice v-if="error" tone="danger" class="mt-4" data-testid="buka-slip-error">{{ error }}</UiNotice>

          <div class="mt-4" data-testid="buka-slip-setuju">
            <UiCheckbox v-model="setuju" label="Saya telah membaca dan memahami ketentuan di atas." :disabled="busy" />
          </div>
        </div>

        <div class="flex flex-wrap justify-end gap-2 border-t border-v5-border-subtle px-6 py-4">
          <UiButton variant="secondary" appearance="v5" :disabled="busy" @click="mintaTutup">Batal</UiButton>
          <UiButton appearance="v5" :disabled="!setuju" :loading="busy" data-testid="buka-slip-lanjutkan" @click="emit('confirm')">Lanjutkan</UiButton>
        </div>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
