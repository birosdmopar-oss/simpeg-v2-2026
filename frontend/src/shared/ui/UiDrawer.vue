<script setup lang="ts">
/**
 * Panel samping V5 (CR-216; Figma B-20 Daftar Pegawai "Panel Filter"): lembar yang masuk dari kanan, lebar maksimum 640
 * (`size="md"`, bawaan) atau 480; di layar sempit selebar layar. Header berisi judul (+ deskripsi opsional) dan tombol ×,
 * slot `tabs` opsional tepat di bawah header (mis. `UiTabs`), badan bergulir mandiri, footer kanan lewat slot `footer`
 * (mis. Reset abu + Terapkan navy). Backdrop sama dengan modal V5 (terang, blur 6).
 *
 * Dibangun di atas radix-vue Dialog seperti `UiFormDialog`: `role="dialog"` berlabel judul, fokus terkunci di dalam
 * panel, Esc / klik backdrop / tombol × menutup (emit `update:open` false), dan fokus kembali ke pemicu saat ditutup.
 * Isi (field, tombol, logika terapkan) milik pemanggil; komponen ini hanya kerangka.
 * Tanpa `description`, `aria-describedby` tidak dipasang (radix kalau tidak akan menunjuk id yang tidak ada).
 */
import { X } from 'lucide-vue-next'
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'radix-vue'

withDefaults(
  defineProps<{
    open: boolean
    title: string
    description?: string
    size?: 'sm' | 'md'
    /** Label aksesibel tombol × (bawaan "Tutup"). */
    closeLabel?: string
    testid?: string
  }>(),
  { description: '', size: 'md', closeLabel: 'Tutup', testid: undefined },
)

const emit = defineEmits<{ 'update:open': [value: boolean] }>()

const LEBAR = { sm: 'sm:max-w-[480px]', md: 'sm:max-w-[640px]' } as const
</script>

<template>
  <DialogRoot :open="open" @update:open="emit('update:open', $event)">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" data-ui="drawer-overlay" />
      <DialogContent
        class="fixed inset-y-0 right-0 z-50 flex w-full flex-col overflow-hidden border-white/75 bg-white shadow-v5-glass-thick focus:outline-none sm:inset-y-3 sm:right-3 sm:w-[calc(100%-1.5rem)] sm:rounded-v5-xl sm:border"
        :class="LEBAR[size]"
        :data-testid="testid"
        data-ui="drawer"
        v-bind="description ? {} : { 'aria-describedby': undefined }"
      >
        <header class="flex items-start justify-between gap-4 px-6 pb-3 pt-6">
          <div class="min-w-0">
            <DialogTitle class="text-[22px] font-semibold leading-[30px] tracking-[-0.3px] text-v5-text">{{ title }}</DialogTitle>
            <DialogDescription v-if="description" class="mt-1 text-[13px] leading-5 text-v5-text-muted">
              {{ description }}
            </DialogDescription>
          </div>
          <DialogClose
            class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
            :aria-label="closeLabel"
            data-ui="drawer-close"
          >
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </header>

        <div v-if="$slots.tabs" class="shrink-0 border-b border-v5-border-subtle px-6" data-ui="drawer-tabs">
          <slot name="tabs" />
        </div>

        <div class="scrollbar-slim min-h-0 flex-1 overflow-y-auto px-6 py-5" data-ui="drawer-body">
          <slot />
        </div>

        <footer v-if="$slots.footer" class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-v5-border-subtle px-6 py-4" data-ui="drawer-footer">
          <slot name="footer" />
        </footer>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
