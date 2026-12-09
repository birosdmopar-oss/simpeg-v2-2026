<script setup lang="ts">
/**
 * Tombol ikon aksi baris (MAKE-099, AGENTS.md §1 "tombol ikon langsung"): untuk daftar umpan (notifikasi, kotak masuk,
 * antrean persetujuan), baris dengan satu aksi, atau dua aksi cepat non-destruktif. Tabel kelola tetap memakai
 * RowActionsMenu (⋮); jangan mencampur keduanya di kolom Aksi yang sama.
 *
 * - `label` wajib = kata kerja + nama baris, menjadi `aria-label` dan teks UiTooltip (mis. "Hapus notifikasi …").
 * - `tone="danger"` = merah (aksi destruktif, letakkan paling kanan; konfirmasi tetap lewat ConfirmDialog di pemanggil).
 * - `disabled` memakai `aria-disabled` (bukan atribut `disabled`) supaya tombol tetap bisa difokus dan tooltip
 *   `disabledReason` terbaca; klik/Enter/Spasi saat disabled tidak memancarkan `click`.
 * - Ukuran `sm` 32 px / `md` 36 px (target klik >= 32); ring fokus 2 lapis biru #4560E6.
 */
import type { Component } from 'vue'
import { computed } from 'vue'

import UiTooltip from './UiTooltip.vue'

const props = withDefaults(
  defineProps<{
    icon: Component
    label: string
    tone?: 'default' | 'danger'
    disabled?: boolean
    /** Alasan aksi sedang tidak boleh; ditampilkan di tooltip saat `disabled`. */
    disabledReason?: string
    testid?: string
    size?: 'sm' | 'md'
    /** CR-245 (aditif): teks tooltip bila beda dari `label` (mis. label "Unduh <nama berkas>", tooltip "Unduh"). */
    tooltip?: string
  }>(),
  { tone: 'default', disabled: false, disabledReason: '', testid: undefined, size: 'sm', tooltip: '' },
)

const emit = defineEmits<{ click: [event: MouseEvent] }>()

const teksTooltip = computed(() => (props.disabled && props.disabledReason ? props.disabledReason : props.tooltip || props.label))

const kelas = computed(() => [
  'inline-grid shrink-0 place-items-center rounded-full transition',
  'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 focus-visible:ring-offset-white',
  props.size === 'md' ? 'h-9 w-9' : 'h-8 w-8',
  props.disabled
    ? 'cursor-not-allowed opacity-40'
    : props.tone === 'danger'
      ? 'text-danger hover:bg-danger-soft'
      : 'text-v5-text-secondary hover:bg-brand-secondary hover:text-brand-primary',
  props.disabled && props.tone === 'danger' ? 'text-danger' : props.disabled ? 'text-v5-text-secondary' : '',
])

function onClick(event: MouseEvent): void {
  if (props.disabled) {
    event.preventDefault()
    return
  }
  emit('click', event)
}
</script>

<template>
  <UiTooltip :content="teksTooltip">
    <button
      type="button"
      :class="kelas"
      :aria-label="label"
      :aria-disabled="disabled || undefined"
      :data-testid="testid"
      :data-tone="tone"
      data-ui="icon-button"
      @click="onClick"
    >
      <component :is="icon" class="h-4 w-4" aria-hidden="true" />
    </button>
  </UiTooltip>
</template>
