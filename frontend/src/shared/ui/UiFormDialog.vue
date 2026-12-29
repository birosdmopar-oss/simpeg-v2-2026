<script setup lang="ts">
/**
 * Kerangka modal form V5 (CR-195, spesifikasi §3.3 Modal / §4.3): lebar 640 (`size="md"`, bawaan) atau 480/800,
 * header berisi judul (+ deskripsi opsional) dan tombol ×, badan bergulir mandiri, footer kanan lewat slot `footer`
 * (mis. Batal abu + Simpan navy). Backdrop terang dengan blur 6 (Elevation/Overlay).
 *
 * Dibangun di atas radix-vue Dialog seperti dialog form yang ada: fokus terkunci di dalam dialog, Esc dan tombol ×
 * menutup (emit `update:open` false), dan fokus kembali ke pemicu saat ditutup. Isi form (field, validasi, submit)
 * tetap milik pemanggil; komponen ini hanya tampilan.
 * CR-295: klik di luar tidak menutup; × / Esc / Batal (`tutup` dari slot `footer`) menutup, dengan konfirmasi "Tutup
 * formulir?" bila formulir terisi/diubah — aturan ada di `UiDialogRoot` (prop `dirty`, `tahan`).
 * Tanpa `description`, `aria-describedby` tidak dipasang (CR-216 R1; radix kalau tidak akan menunjuk id yang tidak ada).
 *
 * CR-245 (V5 Fase 4, Ajukan/Ubah Cuti `2695:13992`): `size="xl"` = lebar 960 dan slot `samping` = panel kanan (mis.
 * kalkulator cuti) di samping isi form pada layar ≥ 1024 px; di bawah itu panel turun ke bawah isi form. Panel ikut
 * badan dialog (satu area gulir), dan fokus/Esc/trap fokus tetap milik radix seperti ukuran lain.
 */
import { X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'

import UiDialogContent from './UiDialogContent.vue'
import UiDialogRoot from './UiDialogRoot.vue'

withDefaults(
  defineProps<{
    open: boolean
    title: string
    description?: string
    size?: 'sm' | 'md' | 'lg' | 'xl'
    /** CR-245: label aksesibel panel samping (`<aside>`), mis. "Kalkulator Cuti". */
    sampingLabel?: string
    /** Label aksesibel tombol × (bawaan "Tutup"). */
    closeLabel?: string
    testid?: string
    /** CR-295: menimpa deteksi otomatis "formulir terisi/diubah" (lihat `UiDialogRoot`). */
    dirty?: boolean
    /** CR-295: abaikan permintaan tutup dari pengguna (mis. selama menyimpan). */
    tahan?: boolean
  }>(),
  { description: '', size: 'md', sampingLabel: '', closeLabel: 'Tutup', testid: undefined, dirty: undefined, tahan: false },
)

/** CR-368 (aditif) `closeAutoFocus`: pemanggil boleh `preventDefault()` agar fokus tidak kembali ke pemicu saat dialog ditutup. */
const emit = defineEmits<{ 'update:open': [value: boolean]; closeAutoFocus: [event: Event] }>()

const LEBAR = { sm: 'max-w-[30rem]', md: 'max-w-[40rem]', lg: 'max-w-[50rem]', xl: 'max-w-[60rem]' } as const
</script>

<template>
  <UiDialogRoot v-slot="{ tutup }" :open="open" :dirty="dirty" :tahan="tahan" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" data-ui="form-dialog-overlay" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 flex max-h-[90vh] w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-v5-xl border border-white/75 bg-white shadow-v5-glass-thick focus:outline-none"
        :class="LEBAR[size]"
        :data-testid="testid"
        data-ui="form-dialog"
        @close-auto-focus="(e: Event) => emit('closeAutoFocus', e)"
        v-bind="description ? {} : { 'aria-describedby': undefined }"
      >
        <header class="flex items-start justify-between gap-4 px-6 pb-4 pt-6">
          <div class="min-w-0">
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">{{ title }}</DialogTitle>
            <DialogDescription v-if="description" class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">
              {{ description }}
            </DialogDescription>
          </div>
          <DialogClose
            class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
            :aria-label="closeLabel"
            data-ui="form-dialog-close"
          >
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-6 pb-6" data-ui="form-dialog-body">
          <div v-if="$slots.samping" class="flex flex-col gap-6 lg:flex-row lg:items-start" data-ui="form-dialog-split">
            <div class="min-w-0 flex-1"><slot :tutup="tutup" /></div>
            <aside
              class="w-full lg:sticky lg:top-0 lg:w-[20rem] lg:shrink-0"
              :aria-label="sampingLabel || undefined"
              data-ui="form-dialog-samping"
            >
              <slot name="samping" />
            </aside>
          </div>
          <slot v-else :tutup="tutup" />
        </div>

        <footer v-if="$slots.footer" class="flex justify-end gap-2 border-t border-v5-border-subtle px-6 py-4" data-ui="form-dialog-footer">
          <slot name="footer" :tutup="tutup" />
        </footer>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
