<script setup lang="ts">
/**
 * Modal konfirmasi aksi destructive (Tech Spec 9.1) — Radix Vue AlertDialog (ADR-020), styling Tailwind.
 *
 * CR-195 (V5 §3.3 Dialog / §4.4): lebar 440, ikon lingkaran di atas, judul + deskripsi rata tengah, dua tombol pill
 * (Batal abu + konfirmasi). Fokus awal di Batal (bawaan radix AlertDialog). Prop aditif `tone`:
 * `confirmation` (navy) | `destructive` (merah, mis. Hapus) | `warning` (amber, mis. Nonaktifkan) | `loading`.
 * Tanpa `tone`, nada dipetakan dari `danger` lama (true → destructive, false → confirmation) sehingga ±40 pemakai tidak
 * berubah perilakunya. `loading` tetap menonaktifkan kedua tombol dan menampilkan "Memproses..." (+ spinner).
 *
 * CR-197 (aditif) `keepOpen`: tombol konfirmasi radix `AlertDialogAction` selalu menutup dialog saat diklik
 * (`@click.prevent` tidak menahannya), sehingga state Memproses tidak pernah terlihat. Dengan `keepOpen` tombol
 * konfirmasi menjadi tombol biasa: dialog tetap terbuka (Batal/Esc nonaktif selama `loading`) sampai pemanggil menutupnya
 * lewat `update:open`. Pemanggil yang memakai `keepOpen` WAJIB menutup dialog sendiri pada sukses maupun gagal.
 * Selama `loading` tombol konfirmasi memakai `aria-disabled` (bukan `disabled`) supaya fokus keyboard tidak lepas ke
 * body (R1 P1); pemanggil mengembalikan fokus ke pemicu setelah dialog ditutup.
 * Tanpa prop ini perilaku lama tidak berubah.
 *
 * CR-229 (aditif, P8 fondasi V5 Fase 3): slot bawaan = isi tambahan di antara deskripsi dan tombol, rata kiri — mis. kotak
 * peringatan (`UiNotice`) atau isian alasan (`UiTextarea`) pada dialog Tolak. Fokus tetap terkunci di dialog (radix
 * FocusScope), sehingga isian di slot bisa dicapai dengan Tab. Tanpa slot, tampilan tidak berubah.
 */
import { CircleAlert, CircleHelp, TriangleAlert, Trash2 } from 'lucide-vue-next'
import {
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogOverlay,
  AlertDialogPortal,
  AlertDialogRoot,
  AlertDialogTitle,
} from 'radix-vue'
import { computed } from 'vue'

import UiSpinner from '@/shared/ui/UiSpinner.vue'

export type ConfirmTone = 'confirmation' | 'destructive' | 'warning' | 'loading'

const props = withDefaults(
  defineProps<{
    open: boolean
    title: string
    description?: string
    confirmLabel?: string
    cancelLabel?: string
    danger?: boolean
    loading?: boolean
    tone?: ConfirmTone
    keepOpen?: boolean
  }>(),
  { description: '', confirmLabel: 'Ya, lanjutkan', cancelLabel: 'Batal', danger: false, loading: false, tone: undefined, keepOpen: false },
)

const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [] }>()

/** `keepOpen`: klik/Enter diabaikan selama memproses (tombol ber-aria-disabled, tetap bisa difokus). */
function onKonfirmasi(): void {
  if (props.loading) return
  emit('confirm')
}

/** Selama memproses dengan `keepOpen`, Esc / klik luar tidak menutup dialog (aksi masih berjalan). */
function onOpenChange(value: boolean): void {
  if (!value && props.keepOpen && props.loading) return
  emit('update:open', value)
}

const nada = computed<ConfirmTone>(() => props.tone ?? (props.danger ? 'destructive' : 'confirmation'))

const GAYA: Record<ConfirmTone, { ikon: typeof Trash2 | null; lingkaran: string; tombol: string }> = {
  confirmation: {
    ikon: CircleHelp,
    lingkaran: 'bg-brand-secondary text-brand-primary',
    tombol: 'bg-brand-primary text-white shadow-v5-button hover:bg-brand-primary-hover active:bg-brand-primary-pressed',
  },
  destructive: {
    ikon: Trash2,
    lingkaran: 'bg-danger-soft text-danger',
    tombol: 'bg-danger text-white hover:bg-danger-strong active:bg-danger-strong',
  },
  warning: {
    ikon: TriangleAlert,
    lingkaran: 'bg-warning-soft text-warning-strong',
    tombol: 'bg-warning text-v5-text hover:brightness-95 active:brightness-90',
  },
  loading: {
    ikon: null,
    lingkaran: 'bg-brand-secondary text-brand-primary',
    tombol: 'bg-brand-primary text-white shadow-v5-button hover:bg-brand-primary-hover active:bg-brand-primary-pressed',
  },
}

/**
 * R1 P1: `danger` lama tanpa `tone` (mis. Nonaktifkan akun, Tolak pengajuan) tetap bernuansa merah tetapi ikonnya
 * peringatan netral; ikon tempat sampah hanya untuk `tone="destructive"` yang diisi eksplisit (aksi hapus).
 */
const gaya = computed(() =>
  nada.value === 'destructive' && props.tone !== 'destructive' ? { ...GAYA.destructive, ikon: CircleAlert } : GAYA[nada.value],
)

const TOMBOL =
  'inline-flex h-[2.375rem] w-full min-w-0 shrink-0 items-center justify-center gap-2 rounded-full px-5 sm:w-auto sm:flex-1 text-[0.875rem] font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60'
</script>

<template>
  <AlertDialogRoot :open="open" @update:open="onOpenChange">
    <AlertDialogPortal>
      <AlertDialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <AlertDialogContent
        class="fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-[27.5rem] -translate-x-1/2 -translate-y-1/2 rounded-v5-xl border border-white/75 bg-white p-6 text-center shadow-v5-glass-thick focus:outline-none"
        :data-tone="nada"
      >
        <span class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-full" :class="gaya.lingkaran" aria-hidden="true" data-ui="confirm-icon">
          <UiSpinner v-if="nada === 'loading'" size="lg" tone="current" decorative />
          <component :is="gaya.ikon" v-else class="h-6 w-6" />
        </span>
        <AlertDialogTitle class="text-[1.25rem] font-semibold leading-7 tracking-[-0.3px] text-v5-text">{{ title }}</AlertDialogTitle>
        <AlertDialogDescription v-if="description" class="mt-2 text-[0.875rem] leading-[1.375rem] text-v5-text-secondary">
          {{ description }}
        </AlertDialogDescription>
        <div v-if="$slots.default" class="mt-4 text-left" data-ui="confirm-isi">
          <slot />
        </div>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row">
          <AlertDialogCancel :class="[TOMBOL, 'bg-v5-disabled text-v5-text hover:bg-v5-secondary-hover']" :disabled="loading">
            {{ cancelLabel }}
          </AlertDialogCancel>
          <AlertDialogAction
            v-if="!keepOpen"
            :class="[TOMBOL, gaya.tombol]"
            :disabled="loading"
            :aria-busy="loading || undefined"
            @click.prevent="emit('confirm')"
          >
            <UiSpinner v-if="loading" size="sm" tone="current" decorative />
            {{ loading ? 'Memproses...' : confirmLabel }}
          </AlertDialogAction>
          <!-- R1 P1: aria-disabled (bukan disabled) selama memproses supaya fokus tetap di tombol ini, di dalam dialog. -->
          <button
            v-else
            type="button"
            :class="[TOMBOL, gaya.tombol, loading ? 'cursor-not-allowed opacity-60' : '']"
            :aria-disabled="loading || undefined"
            :aria-busy="loading || undefined"
            data-ui="confirm-action"
            @click="onKonfirmasi"
          >
            <UiSpinner v-if="loading" size="sm" tone="current" decorative />
            {{ loading ? 'Memproses...' : confirmLabel }}
          </button>
        </div>
      </AlertDialogContent>
    </AlertDialogPortal>
  </AlertDialogRoot>
</template>
