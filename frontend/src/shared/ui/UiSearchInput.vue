<script setup lang="ts">
/**
 * Kotak pencarian dengan ikon kaca pembesar — dipakai FAQ (§4.2.4), Portal Berita (§4.2.3),
 * tabel Daftar Pegawai (§4.1.5) dan daftar chat Halo Simpeg (§4.2.6).
 *
 * CR-195 (V5 §3.2 Input · Search): tinggi 38 (`lg` = 48), radius 12, border #3C3C43 16%, ring fokus 2 lapis.
 * `class`/`style` pemanggil tetap di wadah (lebar), atribut lain — termasuk `data-testid` dan `aria-label` —
 * diteruskan ke `<input>` supaya test dan pembaca layar menyasar kotak ketiknya.
 *
 * CR-278 R1: `labelVisible` (aditif, bawaan false) = `label` tampil sebagai `<label for>` di atas kotak (Body Medium 14, gaya
 * label isian V5), untuk baris filter yang isian lainnya berlabel. Tanpa prop ini label tetap `sr-only` seperti semula.
 *
 * CR-212 R2: `maxChars` = batas keras code point (direktif `vBatasKarakter`), pengganti `maxlength` native UTF-16.
 *
 * Reusable.
 */
import { Search } from 'lucide-vue-next'
import { computed, useAttrs, useId } from 'vue'

import { vBatasKarakter } from './batasKarakter'

defineOptions({ inheritAttrs: false })

withDefaults(
  defineProps<{
    modelValue?: string
    placeholder?: string
    label?: string
    size?: 'md' | 'lg'
    maxChars?: number
    /** CR-278 R1: tampilkan `label` di atas kotak (bawaan: hanya untuk pembaca layar). */
    labelVisible?: boolean
  }>(),
  { modelValue: '', placeholder: 'Cari...', label: 'Cari', size: 'md', maxChars: undefined, labelVisible: false },
)

const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: [] }>()

const id = useId()
const attrs = useAttrs()
/** Kelas & gaya ke wadah; sisanya (data-*, aria-*, name, dst.) ke input. */
const wadah = computed(() => ({ class: attrs.class, style: attrs.style }))
/** `id` diabaikan: id internal dipakai `label for` (R1 P6). */
const keInput = computed(() => Object.fromEntries(Object.entries(attrs).filter(([k]) => k !== 'class' && k !== 'style' && k !== 'id')))
</script>

<template>
  <div class="w-full" v-bind="wadah">
    <label :for="id" :class="labelVisible ? 'mb-1.5 block text-[0.875rem] font-medium leading-5 text-v5-text' : 'sr-only'">{{ label }}</label>
    <div class="relative">
      <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-v5-text-muted" aria-hidden="true" />
      <input
        :id="id"
        type="search"
        :value="modelValue"
        :placeholder="placeholder"
        class="w-full rounded-v5-md border border-v5-border bg-white pl-10 pr-3 text-[0.875rem] text-v5-text outline-none transition placeholder:text-v5-text-muted hover:border-v5-border-hover focus:border-brand-tertiary focus:ring-2 focus:ring-brand-tertiary focus:ring-offset-2 focus:ring-offset-white disabled:cursor-not-allowed disabled:border-v5-border-subtle disabled:bg-slate-100 disabled:text-v5-text-disabled disabled:placeholder:text-v5-text-disabled"
        :class="size === 'lg' ? 'h-12' : 'h-[2.375rem]'"
        v-bind="keInput"
        v-batas-karakter="maxChars"
        @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
        @keyup.enter="emit('submit')"
      />
    </div>
  </div>
</template>
