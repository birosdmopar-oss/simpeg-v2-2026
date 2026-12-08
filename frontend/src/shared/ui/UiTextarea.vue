<script setup lang="ts">
/**
 * Isian teks panjang V5 (CR-229, P8 fondasi V5 Fase 3; Figma §32 State Gallery / dialog alasan & paragraf). Pengganti
 * `<textarea>` lokal per fitur — dipakai juga oleh `FormField type="textarea"`.
 *
 * - Tampilan senada `UiTextField` V5: radius 12, border 16%, ring fokus 2 lapis; galat = border + teks merah berikon.
 * - Label terhubung (`for`/`id`), wajib ditandai `*` dan `aria-required`; galat `role="alert"` dihubungkan lewat
 *   `aria-describedby` bersama teks bantu/penghitung.
 * - `maxChars` = batas keras code point (direktif `vBatasKarakter`, CR-212) + penghitung "n/maks" (`aria-live="polite"`)
 *   di kanan baris bantu; saat galat penghitung tetap tampil di baris sendiri di bawah galat.
 * - `layout="inline"`: label kiri 180 px + isian kanan pada layar ≥ 640 px (form modal V5, CR-195).
 * - Keyboard: textarea asli (Tab, Enter = baris baru, Shift+Tab).
 * - CR-232 (aditif): `testid` = `data-testid` pada textarea (pesan galatnya `<testid>-error`); `ariaRequired` (bila diisi)
 *   menimpa `aria-required` turunan `required`, mis. "false" eksplisit untuk isian opsional.
 */
import { CircleAlert } from 'lucide-vue-next'
import { computed, useId } from 'vue'

import { panjangKarakter, teksHitung, vBatasKarakter } from './batasKarakter'

const props = withDefaults(
  defineProps<{
    modelValue?: string | number | null
    label: string
    name?: string
    placeholder?: string
    rows?: number
    required?: boolean
    disabled?: boolean
    readonly?: boolean
    error?: string
    hint?: string
    maxChars?: number
    layout?: 'stacked' | 'inline'
    /** id elemen textarea; bawaan dibuat otomatis. */
    id?: string
    /** CR-232: `data-testid` textarea; galatnya memakai `<testid>-error`. */
    testid?: string
    /** CR-232: menimpa `aria-required` bawaan (turunan `required`). */
    ariaRequired?: boolean
  }>(),
  {
    modelValue: '',
    name: undefined,
    placeholder: '',
    rows: 3,
    required: false,
    disabled: false,
    readonly: false,
    error: '',
    hint: '',
    maxChars: undefined,
    layout: 'stacked',
    id: undefined,
    testid: undefined,
    ariaRequired: undefined,
  },
)

const emit = defineEmits<{ 'update:modelValue': [value: string]; blur: [] }>()

const idOtomatis = useId()
const idIsian = computed(() => props.id ?? idOtomatis)
const nilai = computed(() => String(props.modelValue ?? ''))
const batasAktif = computed(() => typeof props.maxChars === 'number' && props.maxChars > 0)
const jumlahKarakter = computed(() => panjangKarakter(nilai.value))
const describedBy = computed(
  () =>
    [props.error ? `${idIsian.value}-error` : '', !props.error && props.hint ? `${idIsian.value}-hint` : '', batasAktif.value ? `${idIsian.value}-hitung` : '']
      .filter(Boolean)
      .join(' ') || undefined,
)
const kolomKanan = computed(() => (props.layout === 'inline' ? 'sm:col-start-2' : ''))

const kelasIsian = computed(() => [
  'block w-full rounded-v5-md border bg-white px-[0.875rem] py-2.5 text-[0.875rem] leading-[1.375rem] text-v5-text outline-none transition placeholder:text-v5-text-muted',
  'disabled:cursor-not-allowed disabled:bg-v5-disabled disabled:text-v5-text-disabled read-only:bg-slate-50',
  props.error
    ? 'border-danger focus:ring-2 focus:ring-danger focus:ring-offset-2'
    : 'border-v5-border hover:border-v5-border-hover focus:border-brand-tertiary focus:ring-2 focus:ring-brand-tertiary focus:ring-offset-2',
])

const kelasLabel = computed(() => [
  'mb-1 block text-[0.8125rem] font-medium leading-5',
  props.error ? 'text-danger-strong' : 'text-v5-text',
  props.layout === 'inline' ? 'sm:mb-0 sm:pt-[0.5625rem]' : '',
])

function onInput(event: Event): void {
  emit('update:modelValue', (event.target as HTMLTextAreaElement).value)
}
</script>

<template>
  <div
    class="w-full"
    :class="layout === 'inline' ? 'sm:grid sm:grid-cols-[11.25rem_minmax(0,1fr)] sm:items-start sm:gap-x-4' : ''"
    :data-layout="layout === 'inline' ? 'inline' : undefined"
    data-ui="textarea"
  >
    <label :for="idIsian" :class="kelasLabel">
      {{ label }}<span v-if="required" class="text-danger-strong"> *</span>
    </label>
    <textarea
      :id="idIsian"
      v-batas-karakter="maxChars"
      :name="name"
      :value="nilai"
      :placeholder="placeholder"
      :rows="rows"
      :class="kelasIsian"
      :disabled="disabled"
      :readonly="readonly"
      :aria-required="ariaRequired ?? (required || undefined)"
      :data-testid="testid"
      :aria-invalid="Boolean(error)"
      :aria-describedby="describedBy"
      @input="onInput"
      @blur="emit('blur')"
    />
    <p v-if="error" :id="`${idIsian}-error`" class="mt-1 flex items-start gap-1 text-[0.8125rem] leading-5 text-danger-strong" :class="kolomKanan" role="alert" :data-testid="testid ? `${testid}-error` : undefined">
      <CircleAlert class="mt-[0.1875rem] h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span>{{ error }}</span>
    </p>
    <p v-else-if="hint && !batasAktif" :id="`${idIsian}-hint`" class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted" :class="kolomKanan">{{ hint }}</p>
    <!-- Baris bantu + penghitung "n/maks" di kanan (CR-212); saat galat, penghitung di baris sendiri di bawah galat. -->
    <p
      v-if="batasAktif"
      class="mt-1 flex items-start gap-3 text-[0.8125rem] leading-5 text-v5-text-muted"
      :class="[kolomKanan, error || !hint ? 'justify-end' : 'justify-between']"
    >
      <span v-if="hint && !error" :id="`${idIsian}-hint`">{{ hint }}</span>
      <span
        :id="`${idIsian}-hitung`"
        class="shrink-0 tabular-nums"
        :class="jumlahKarakter >= (maxChars as number) ? 'font-medium text-v5-text' : ''"
        data-ui="hitung-karakter"
        aria-live="polite"
        >{{ teksHitung(jumlahKarakter, maxChars as number) }}</span
      >
    </p>
  </div>
</template>
