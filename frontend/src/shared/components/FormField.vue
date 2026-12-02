<script setup lang="ts">
/**
 * FormField generik (ADR-026): label + input/select + pesan error. Dipakai lintas modul.
 * Dipasangkan dengan VeeValidate `useField`/`defineField` di komponen pemanggil.
 *
 * CR-028 (MIG-001b): tampilan mengikuti design system redesign (Laporan Redesign §3.4–§3.6). Tipe text/password/
 * number/date dirender lewat `UiTextField` (tampilan stacked: label di atas kotak), tipe `select` lewat `UiSelect`, dan
 * tipe `checkbox` lewat `UiCheckbox`;
 * `error` dipetakan ke state error komponen itu (pesan role="alert", aria-invalid, aria-describedby), `hint` ke teks
 * bantu. API FormField tidak berubah, jadi pemanggil lama (form admin, login, ganti/reset password) cukup memakainya.
 *
 * Tipe `html`: textarea tinggi (kode HTML) + tombol "Pratinjau" yang merender isi lewat sanitizeHtml() (SafeHtml).
 * Kontainer pratinjau dirender v-if, jadi aria-controls tombol hanya dipasang selama pratinjau terbuka.
 * Tipe `checkbox` (flag 1/0 master, CR-009): kotak centang dengan label di sampingnya; nilai '1' tercentang, emit
 * '1'/'0'.
 *
 * CR-212: `maxChars` (tipe textarea) = batas keras per code point (seperti `mb_strlen` BE): karakter ke-(maks+1) tidak
 * masuk saat diketik, tempelan dipotong di batas, dan penghitung "n/maks" tampil di kanan baris bantu
 * (`shared/ui/batasKarakter.ts`).
 */
import { CircleAlert } from 'lucide-vue-next'
import { computed, defineAsyncComponent, ref, useId } from 'vue'

import UiCheckbox from '@/shared/ui/UiCheckbox.vue'
import UiSelect from '@/shared/ui/UiSelect.vue'
import UiTextField from '@/shared/ui/UiTextField.vue'
import { panjangKarakter, rapikanKeBatas, teksHitung, tempelDalamBatas, tolakSisipanLebih } from '@/shared/ui/batasKarakter'

// Dimuat saat pratinjau dibuka saja: FormField dipakai halaman login, DOMPurify tidak perlu ikut di bundel itu.
const SafeHtml = defineAsyncComponent(() => import('./SafeHtml.vue'))

const props = withDefaults(
  defineProps<{
    label: string
    modelValue: string | number | null | undefined
    type?: 'text' | 'password' | 'select' | 'number' | 'date' | 'textarea' | 'html' | 'checkbox'
    placeholder?: string
    error?: string
    hint?: string
    required?: boolean
    disabled?: boolean
    autocomplete?: string
    inputmode?: 'text' | 'numeric' | 'decimal'
    options?: Array<{ value: string | number; label: string }>
    name?: string
    /** Select opsional: pilihan kosong (placeholder) bisa dipilih lagi untuk mengosongkan nilai. */
    allowEmpty?: boolean
    /** CR-190: tampilan V5 untuk tipe text/password/number/date (UiTextField `appearance="v5"`). Aditif. */
    appearance?: 'default' | 'v5'
    /**
     * CR-195: `inline` = label kiri 180 px + kontrol kanan pada layar >= 640 px (form modal V5), bertumpuk di bawahnya.
     * Aditif; bawaan `stacked` (label di atas, dipakai FORM_GRID_CLASS) tidak berubah.
     */
    layout?: 'stacked' | 'inline'
    /** CR-212: batas keras jumlah karakter (code point) untuk tipe textarea + penghitung "n/maks". */
    maxChars?: number
  }>(),
  {
    appearance: 'default',
    layout: 'stacked',
    type: 'text',
    placeholder: '',
    error: '',
    hint: '',
    required: false,
    disabled: false,
    autocomplete: undefined,
    inputmode: undefined,
    options: () => [],
    name: undefined,
    allowEmpty: false,
    maxChars: undefined,
  },
)

const emit = defineEmits<{ 'update:modelValue': [value: string]; blur: [] }>()

const id = useId()
const previewing = ref(false)

const isTextLike = computed(() => ['text', 'password', 'number', 'date'].includes(props.type))
const state = computed<'default' | 'error'>(() => (props.error ? 'error' : 'default'))
/** Error menang atas hint (pola lama: hanya satu baris teks di bawah field). */
const helpText = computed(() => props.error || props.hint)

/** Kelas kotak untuk textarea/html — senada dengan UiTextField (§3.4). */
const areaClass = computed(() => [
  // CR-195: senada field V5 (radius 12, border 16%, ring fokus 2 lapis).
  'block w-full rounded-v5-md border bg-white px-[14px] py-2.5 text-[14px] leading-[22px] text-v5-text outline-none transition placeholder:text-v5-text-muted',
  'disabled:cursor-not-allowed disabled:bg-v5-disabled disabled:text-v5-text-disabled',
  props.error
    ? 'border-danger focus:ring-2 focus:ring-danger focus:ring-offset-2'
    : 'border-v5-border hover:border-v5-border-hover focus:border-brand-tertiary focus:ring-2 focus:ring-brand-tertiary focus:ring-offset-2',
])

const labelClass = computed(() => [
  'block text-[13px] font-medium leading-5',
  props.error ? 'text-danger-strong' : 'text-v5-text',
  props.layout === 'inline' ? 'sm:pt-[9px]' : '',
])

/** CR-195: layout inline untuk textarea/html/checkbox — label kiri 180 px, kontrol (lebar penuh kolom kanan). */
const inlineWrap = computed(() =>
  props.layout === 'inline' ? 'sm:grid sm:grid-cols-[180px_minmax(0,1fr)] sm:items-start sm:gap-x-4' : '',
)

function onInput(event: Event): void {
  const el = event.target as HTMLInputElement | HTMLTextAreaElement
  // IME: jangan memangkas di tengah komposisi; dirapikan saat `compositionend`.
  const sedangKomposisi = (event as InputEvent).isComposing === true
  emit('update:modelValue', batasAktif.value && !sedangKomposisi ? rapikanKeBatas(el, props.maxChars as number) : el.value)
}

const batasAktif = computed(() => props.type === 'textarea' && typeof props.maxChars === 'number' && props.maxChars > 0)
const jumlahKarakter = computed(() => panjangKarakter(String(props.modelValue ?? '')))
const describedBy = computed(() => [props.error ? `${id}-error` : '', batasAktif.value ? `${id}-hitung` : ''].filter(Boolean).join(' ') || undefined)

function onBeforeInput(event: Event): void {
  if (batasAktif.value) tolakSisipanLebih(event, props.maxChars as number)
}

function onPaste(event: ClipboardEvent): void {
  if (!batasAktif.value) return
  const baru = tempelDalamBatas(event, props.maxChars as number)
  if (baru !== null) emit('update:modelValue', baru)
}

function onCompositionEnd(event: CompositionEvent): void {
  if (batasAktif.value) emit('update:modelValue', rapikanKeBatas(event.target as HTMLTextAreaElement, props.maxChars as number))
}

const checked = computed(() => String(props.modelValue ?? '') === '1')

function onCheck(value: boolean): void {
  emit('update:modelValue', value ? '1' : '0')
}
</script>

<template>
  <UiTextField
    v-if="isTextLike"
    :model-value="modelValue ?? ''"
    :name="name"
    :label="label"
    :type="type"
    :placeholder="placeholder"
    :required="required"
    :disabled="disabled"
    :autocomplete="autocomplete"
    :inputmode="inputmode"
    :appearance="appearance === 'v5' ? 'v5' : 'stacked'"
    :layout="layout"
    :state="state"
    :help-text="helpText"
    @update:model-value="emit('update:modelValue', $event)"
    @blur="emit('blur')"
  >
    <template v-if="$slots.suffix" #suffix>
      <slot name="suffix" />
    </template>
  </UiTextField>

  <UiSelect
    v-else-if="type === 'select'"
    :model-value="modelValue ?? ''"
    :name="name"
    :label="label"
    :placeholder="placeholder || 'Pilih...'"
    :options="options"
    :required="required"
    :disabled="disabled"
    :clearable="allowEmpty"
    :layout="layout"
    :state="state"
    :help-text="helpText"
    @update:model-value="emit('update:modelValue', $event)"
    @blur="emit('blur')"
  />

  <div v-else class="w-full" :class="inlineWrap" :data-layout="layout === 'inline' ? 'inline' : undefined">
    <UiCheckbox
      v-if="type === 'checkbox'"
      :model-value="checked"
      :name="name"
      :disabled="disabled"
      :invalid="Boolean(error)"
      :described-by="error ? `${id}-error` : undefined"
      :class="layout === 'inline' ? 'sm:col-start-2' : ''"
      @update:model-value="onCheck"
    >
      <span class="text-[14px]" :class="error ? 'text-danger-strong' : disabled ? 'text-v5-text-disabled' : 'text-v5-text'">
        {{ label }}<span v-if="required" class="text-danger-strong"> *</span>
      </span>
    </UiCheckbox>

    <div v-else-if="type === 'html'" class="mb-1 flex items-center justify-between gap-2">
      <label :for="id" :class="labelClass">
        {{ label }}<span v-if="required" class="text-danger-strong"> *</span>
      </label>
      <button
        type="button"
        class="rounded-full border border-v5-border px-3 py-1 text-caption font-medium text-v5-text hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
        :aria-pressed="previewing"
        :aria-controls="previewing ? `${id}-preview` : undefined"
        data-testid="html-preview-toggle"
        @click="previewing = !previewing"
      >
        {{ previewing ? 'Tutup pratinjau' : 'Pratinjau' }}
      </button>
    </div>
    <label v-else :for="id" :class="[labelClass, 'mb-1', layout === 'inline' ? 'sm:mb-0' : '']">
      {{ label }}<span v-if="required" class="text-danger-strong"> *</span>
    </label>

    <textarea
      v-if="type === 'textarea'"
      :id="id"
      :name="name"
      :value="String(modelValue ?? '')"
      :placeholder="placeholder"
      :class="areaClass"
      :disabled="disabled"
      rows="3"
      :aria-invalid="Boolean(error)"
      :aria-describedby="describedBy"
      @beforeinput="onBeforeInput"
      @paste="onPaste"
      @compositionend="onCompositionEnd"
      @input="onInput"
      @blur="emit('blur')"
    />

    <template v-else-if="type === 'html'">
      <textarea
        v-show="!previewing"
        :id="id"
        :name="name"
        :value="String(modelValue ?? '')"
        :placeholder="placeholder"
        :class="[areaClass, 'font-mono text-xs leading-relaxed']"
        :disabled="disabled"
        rows="14"
        spellcheck="false"
        :aria-invalid="Boolean(error)"
        :aria-describedby="error ? `${id}-error` : undefined"
        @input="onInput"
        @blur="emit('blur')"
      />
      <div
        v-if="previewing"
        :id="`${id}-preview`"
        class="max-h-[50vh] min-h-[10rem] overflow-y-auto rounded-v5-md border border-dashed border-v5-border bg-white p-3"
        :class="layout === 'inline' ? 'sm:col-start-2' : ''"
        data-testid="html-preview"
      >
        <p class="mb-2 text-xs text-slate-400">Pratinjau — tag/atribut di luar daftar yang diizinkan tidak ditampilkan.</p>
        <SafeHtml :html="String(modelValue ?? '')" empty-text="Belum ada konten untuk dipratinjau." />
      </div>
    </template>

    <p
      v-if="error"
      :id="`${id}-error`"
      class="mt-1 flex items-start gap-1 text-[13px] leading-5 text-danger-strong"
      :class="layout === 'inline' ? 'sm:col-start-2' : ''"
      role="alert"
    >
      <CircleAlert class="mt-[3px] h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span>{{ error }}</span>
    </p>
    <p v-else-if="hint && !batasAktif" class="mt-1 text-[13px] leading-5 text-v5-text-muted" :class="layout === 'inline' ? 'sm:col-start-2' : ''">{{ hint }}</p>
    <!-- CR-212: baris bantu + penghitung "n/maks" di kanan (saat galat, penghitung di baris sendiri di bawah galat). -->
    <p
      v-if="batasAktif"
      class="mt-1 flex items-start gap-3 text-[13px] leading-5 text-v5-text-muted"
      :class="[layout === 'inline' ? 'sm:col-start-2' : '', error || !hint ? 'justify-end' : 'justify-between']"
    >
      <span v-if="hint && !error">{{ hint }}</span>
      <span
        :id="`${id}-hitung`"
        class="shrink-0 tabular-nums"
        :class="jumlahKarakter >= (maxChars as number) ? 'font-medium text-v5-text' : ''"
        data-ui="hitung-karakter"
        aria-live="polite"
        >{{ teksHitung(jumlahKarakter, maxChars as number) }}</span
      >
    </p>
  </div>
</template>
