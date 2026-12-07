<script setup lang="ts">
/**
 * Chip V5 (CR-216; Figma B-20 Daftar Pegawai "chip filter aktif"): pil kecil berisi teks (mis. "Status: Aktif") dengan
 * tombol × opsional untuk menghapusnya. Teks lewat prop `label` atau slot bawaan.
 *
 * Aksesibilitas: tombol × adalah `<button>` asli (Tab, Enter/Spasi) dengan `aria-label` "Hapus <label>" (bisa diganti
 * lewat `removeLabel`), cincin fokus terlihat, dan area sentuh 24 px. Chip sendiri bukan kontrol; pemakai yang menaruh
 * beberapa chip membungkusnya dalam daftar (`ul`/`li`) atau grup berlabel.
 */
import { X } from 'lucide-vue-next'
import { computed } from 'vue'

const props = withDefaults(
  defineProps<{
    label?: string
    removable?: boolean
    /** Label aksesibel tombol × (bawaan "Hapus <label>"). */
    removeLabel?: string
    disabled?: boolean
    testid?: string
  }>(),
  { label: '', removable: true, removeLabel: '', disabled: false, testid: undefined },
)

const emit = defineEmits<{ remove: [] }>()

const labelHapus = computed(() => props.removeLabel || `Hapus ${props.label}`.trim())
</script>

<template>
  <span
    class="inline-flex max-w-full items-center gap-1 rounded-full bg-brand-secondary py-1 pl-3 text-[0.8125rem] font-medium leading-5 text-brand-primary"
    :class="removable ? 'pr-1' : 'pr-3'"
    :data-testid="testid"
    data-ui="chip"
  >
    <span class="min-w-0 truncate"><slot>{{ label }}</slot></span>
    <button
      v-if="removable"
      type="button"
      class="-my-1 grid h-7 w-7 shrink-0 place-items-center rounded-full text-brand-primary transition hover:bg-brand-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary disabled:cursor-not-allowed disabled:opacity-50"
      :aria-label="labelHapus"
      :disabled="disabled"
      data-ui="chip-remove"
      @click="emit('remove')"
    >
      <X class="h-3.5 w-3.5" aria-hidden="true" />
    </button>
  </span>
</template>
