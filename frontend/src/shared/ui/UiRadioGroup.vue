<script setup lang="ts">
/**
 * Grup radio — dipakai "Jenis Kelamin" dan "Status Perkawinan" pada form Detail Pegawai (§4.1.6, Gambar 22).
 * Bulatan biru aktif brand.tertiary (#4560E6, CR-194) saat terpilih (senada checkbox §3.6). Memakai <input type="radio"> asli sehingga
 * navigasi panah, fokus, dan pembaca layar bekerja tanpa skrip tambahan.
 *
 * CR-215 (aditif): `appearance="pill"` = pil bersegmen (mis. penghubung DAN/ATAU antar kriteria Pencarian Lanjutan, V5):
 * radio asli tetap pembawa nilai (tersembunyi), pil terpilih navy, fokus bercincin. `labelHidden` menyembunyikan legend
 * secara visual (tetap dibaca pembaca layar).
 *
 * MAKE-505 (aditif): `disabledReason` pada opsi nonaktif (tampilan `radio`) = alasan opsi belum bisa dipilih, mis. jalur
 * "Kode Etik" → "Menunggu arahan pimpinan". Tampil sebagai UiTooltip pada ikon info yang bisa difokus keyboard, dan
 * dirujuk `aria-describedby` radio itu (teks sr-only) supaya terbaca pembaca layar. Tanpa prop ini tampilan tidak berubah.
 *
 * Reusable.
 */
import { Info } from 'lucide-vue-next'
import { useId } from 'vue'

import UiTooltip from './UiTooltip.vue'

export type RadioOption = { value: string; label: string; disabled?: boolean; testid?: string; disabledReason?: string }

withDefaults(
  defineProps<{
    modelValue?: string
    options: RadioOption[]
    label?: string
    name?: string
    required?: boolean
    disabled?: boolean
    state?: 'default' | 'error'
    helpText?: string
    /** CR-239 (aditif): id elemen lain yang ikut menjelaskan isian (mis. UiFieldMarker), digabung dengan teks bantu di aria-describedby. */
    describedby?: string
    /** `column` = satu opsi per baris (daftar alasan panjang); default `row` membungkus ke samping. */
    direction?: 'row' | 'column'
    /** `pill` = pil bersegmen dalam satu kapsul (CR-215); default `radio` = bulatan + label. */
    appearance?: 'radio' | 'pill'
    /** Legend hanya untuk pembaca layar (CR-215). */
    labelHidden?: boolean
  }>(),
  {
    modelValue: '',
    label: '',
    name: undefined,
    required: false,
    disabled: false,
    state: 'default',
    helpText: '',
    direction: 'row',
    appearance: 'radio',
    labelHidden: false,
  },
)

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const id = useId()

/** Opsi nonaktif yang punya alasan (tampilan radio). */
const alasanNonaktif = (opt: RadioOption): boolean => opt.disabled === true && !!opt.disabledReason
</script>

<template>
  <fieldset
    class="min-w-0"
    role="radiogroup"
    :aria-required="required || undefined"
    :aria-invalid="state === 'error' || undefined"
    :aria-labelledby="label ? `${id}-legend` : undefined"
    :aria-describedby="[helpText ? `${id}-help` : '', describedby ?? ''].filter(Boolean).join(' ') || undefined"
  >
    <!-- CR-231 (catatan review CR-230): role radiogroup + aria-required/aria-invalid agar "wajib" & galat terbaca pembaca
         layar (tanda * hanya visual); tanpa atribut `required` asli supaya tidak memicu validasi bawaan browser. -->
    <legend
      v-if="label"
      :id="`${id}-legend`"
      :class="labelHidden ? 'sr-only' : ['mb-2 text-[0.8125rem] font-medium leading-5', state === 'error' ? 'text-danger-strong' : 'text-v5-text']"
    >
      {{ label }}<span v-if="required" class="text-danger-strong"> *</span>
    </legend>

    <div
      v-if="appearance === 'pill'"
      class="inline-flex rounded-full border bg-white p-0.5"
      :class="state === 'error' ? 'border-danger' : 'border-v5-border-strong'"
      data-ui="radio-pill"
    >
      <label
        v-for="opt in options"
        :key="opt.value"
        class="relative"
        :class="disabled || opt.disabled ? 'cursor-not-allowed' : 'cursor-pointer'"
      >
        <input
          type="radio"
          class="peer absolute inset-0 h-full w-full opacity-0 disabled:cursor-not-allowed"
          :name="name ?? id"
          :value="opt.value"
          :checked="modelValue === opt.value"
          :disabled="disabled || opt.disabled"
          :data-testid="opt.testid"
          @change="emit('update:modelValue', opt.value)"
        />
        <span
          class="pointer-events-none block rounded-full px-3 py-1 text-[0.8125rem] font-medium leading-5 transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
          :class="
            modelValue === opt.value
              ? disabled || opt.disabled ? 'bg-brand-primary/40 text-white' : 'bg-brand-primary text-white'
              : disabled || opt.disabled ? 'text-v5-text-disabled' : 'text-v5-text-secondary peer-hover:bg-slate-100'
          "
        >
          {{ opt.label }}
        </span>
      </label>
    </div>

    <div v-else :class="direction === 'column' ? 'flex flex-col gap-y-2' : 'flex flex-wrap items-center gap-x-6 gap-y-2'">
      <label
        v-for="(opt, i) in options"
        :key="opt.value"
        class="group inline-flex items-center gap-2 text-[0.875rem]"
        :class="disabled || opt.disabled ? 'cursor-not-allowed text-v5-text-disabled' : 'cursor-pointer text-v5-text'"
      >
        <span class="relative inline-flex h-5 w-5 shrink-0">
          <input
            type="radio"
            class="peer absolute inset-0 h-full w-full opacity-0 disabled:cursor-not-allowed"
            :name="name ?? id"
            :value="opt.value"
            :checked="modelValue === opt.value"
            :disabled="disabled || opt.disabled"
            :data-testid="opt.testid"
            :aria-describedby="alasanNonaktif(opt) ? `${id}-alasan-${i}` : undefined"
            @change="emit('update:modelValue', opt.value)"
          />
          <span
            class="pointer-events-none flex h-5 w-5 items-center justify-center rounded-full border-[1.5px] bg-white transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
            :class="[
              modelValue === opt.value
                ? disabled ? 'border-brand-tertiary/40' : 'border-brand-tertiary'
                : state === 'error' ? 'border-danger' : 'border-v5-border-strong group-hover:border-brand-tertiary',
            ]"
          >
            <span
              v-if="modelValue === opt.value"
              class="h-2.5 w-2.5 rounded-full"
              :class="disabled ? 'bg-brand-tertiary/40' : 'bg-brand-tertiary'"
            />
          </span>
        </span>
        {{ opt.label }}
        <template v-if="alasanNonaktif(opt)">
          <span :id="`${id}-alasan-${i}`" class="sr-only">{{ opt.disabledReason }}</span>
          <UiTooltip :content="opt.disabledReason ?? ''">
            <span
              tabindex="0"
              class="inline-flex rounded-full text-v5-text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
              data-ui="radio-alasan"
              role="img"
              :aria-label="opt.disabledReason"
            >
              <Info class="h-4 w-4" aria-hidden="true" />
            </span>
          </UiTooltip>
        </template>
      </label>
    </div>

    <p v-if="helpText" :id="`${id}-help`" class="mt-1 text-[0.8125rem] leading-5" :class="state === 'error' ? 'text-danger-strong' : 'text-v5-text-muted'">
      {{ helpText }}
    </p>
  </fieldset>
</template>
