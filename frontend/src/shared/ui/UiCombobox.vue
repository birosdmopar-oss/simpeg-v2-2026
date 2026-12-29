<script setup lang="ts">
/**
 * Kolom teks bebas dengan saran (AGENTS.md bagian 3, CR-060) — pengganti `<input list>` + `<datalist>` bawaan browser.
 * Hanya KONTROL (dipasang pembungkusnya, UiTextField `suggestions`): nilai tetap teks bebas; saran hanya membantu mengisi.
 *
 * ARIA: `role="combobox"` + `aria-autocomplete="list"`, daftar `role="listbox"` berisi `role="option"`, fokus tetap di
 * kolom ketik (`aria-activedescendant`). Keyboard: ↓/↑ membuka dan memindah saran aktif, Enter memilih saran aktif (tanpa
 * saran aktif, Enter dibiarkan untuk form), Esc menutup daftar saja, Tab menutup. Saran disaring (huruf besar/kecil
 * diabaikan, berisi teks ketikan); daftar tidak tampil bila tidak ada yang cocok.
 *
 * Aditif (MAKE-073 review B3 R8): `saringLokal = false` menampilkan saran apa adanya (mis. hasil pencarian server yang cocok
 * lewat kolom lain); event `pilih` memancarkan indeks saran di `suggestions` yang dipilih, agar pemanggil dapat memetakan
 * pilihan ke id walau labelnya kembar.
 *
 * Aditif (CR-260): `keterangan` (sejajar `suggestions`) menampilkan baris kedua berwarna redup di bawah saran (mis. jabatan ·
 * unit pegawai); ikut terbaca sebagai bagian nama aksesibel option. Nilai yang dipilih tetap teks saran.
 */
import { PopoverAnchor, PopoverContent, PopoverPortal, PopoverRoot } from 'radix-vue'
import { computed, nextTick, ref } from 'vue'

import { vBatasKarakter } from './batasKarakter'
import { useTandaiIsian } from './dialogTutup'

const props = withDefaults(
  defineProps<{
    modelValue?: string | null
    suggestions?: string[]
    /** CR-260: baris kedua per saran (indeks sama dengan `suggestions`); kosong = satu baris (perilaku lama). */
    keterangan?: (string | null | undefined)[]
    id?: string
    name?: string
    placeholder?: string
    disabled?: boolean
    readonly?: boolean
    invalid?: boolean
    describedby?: string
    required?: boolean
    controlClass?: string | unknown[]
    inputmode?: 'text' | 'numeric' | 'decimal' | 'tel' | 'email' | 'search'
    autocomplete?: string
    ariaLabel?: string
    /** false = saran tidak disaring teks ketikan (hasil server). Bawaan true (perilaku lama). */
    saringLokal?: boolean
    /** CR-212 R2: batas keras jumlah karakter (code point). */
    maxChars?: number
    /**
     * CR-261: daftar saran selalu membuka ke bawah (tidak membalik ke atas menutupi label). Tinggi daftar mengikuti ruang di
     * bawah kotak (min. 10rem, maks. 21rem ≈ 6 saran dua baris, CR-262) dan menggulir sendiri. Bawaan false (perilaku
     * lama: membalik bila sempit).
     */
    tetapDiBawah?: boolean
  }>(),
  {
    modelValue: '',
    suggestions: () => [],
    keterangan: () => [],
    id: undefined,
    name: undefined,
    placeholder: '',
    disabled: false,
    readonly: false,
    invalid: false,
    describedby: undefined,
    required: false,
    controlClass: '',
    inputmode: undefined,
    autocomplete: 'off',
    ariaLabel: undefined,
    saringLokal: true,
    tetapDiBawah: false,
  },
)

const emit = defineEmits<{ 'update:modelValue': [value: string]; blur: []; focus: []; pilih: [indeks: number] }>()
// CR-295: perubahan oleh pengguna menandai formulir modal "terisi/diubah" (tanpa peristiwa asli yang bisa ditangkap).
const tandaiIsian = useTandaiIsian()

const MAX_SHOWN = 50

/** CR-261/CR-262: tinggi daftar mengikuti ruang di bawah kotak (variabel radix popper), 10rem–21rem (≈ 6 saran dua baris). */
const GAYA_TETAP_DI_BAWAH = { maxHeight: 'clamp(10rem, calc(var(--radix-popper-available-height, 21rem) - 0.5rem), 21rem)' }

const input = ref<HTMLInputElement | null>(null)
const open = ref(false)
const active = ref(-1)
const root = ref<HTMLElement | null>(null)

const text = computed(() => String(props.modelValue ?? ''))
/** Saran yang tampil beserta indeks asalnya di `suggestions`. */
const daftar = computed(() => {
  const q = text.value.trim().toLowerCase()
  const semua = props.suggestions.map((teks, asal) => ({ teks, asal, ket: props.keterangan[asal] ?? '' }))
  const list = q === '' || !props.saringLokal ? semua : semua.filter((s) => s.teks.toLowerCase().includes(q) && s.teks.toLowerCase() !== q)
  return list.slice(0, MAX_SHOWN)
})
const matches = computed(() => daftar.value.map((s) => s.teks))

const listId = computed(() => `${props.id ?? 'ui-combobox'}-list`)
const optionId = (i: number): string => `${props.id ?? 'ui-combobox'}-opt-${i}`
const showList = computed(() => open.value && matches.value.length > 0 && !props.disabled && !props.readonly)
const activeId = computed(() => (showList.value && active.value >= 0 ? optionId(active.value) : undefined))

function show(): void {
  if (props.disabled || props.readonly) return
  open.value = true
}

function hide(): void {
  open.value = false
  active.value = -1
}

function onInput(e: Event): void {
  emit('update:modelValue', (e.target as HTMLInputElement).value)
  active.value = -1
  show()
}

function choose(value: string, asal?: number): void {
  tandaiIsian()
  emit('update:modelValue', value)
  if (asal !== undefined) emit('pilih', asal)
  hide()
  void nextTick(() => input.value?.focus())
}

function onKeydown(e: KeyboardEvent): void {
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
    if (matches.value.length === 0) return
    e.preventDefault()
    if (!open.value) show()
    const n = matches.value.length
    active.value = e.key === 'ArrowDown' ? (active.value + 1) % n : (active.value - 1 + n) % n
    void nextTick(() => document.getElementById(optionId(active.value))?.scrollIntoView?.({ block: 'nearest' }))
  } else if (e.key === 'Enter' && showList.value && active.value >= 0) {
    e.preventDefault()
    const s = daftar.value[active.value]
    if (s) choose(s.teks, s.asal)
    else choose(text.value)
  } else if (e.key === 'Escape' && open.value) {
    e.stopPropagation() // Esc menutup daftar, bukan dialog di belakangnya
    hide()
  } else if (e.key === 'Tab') {
    hide()
  }
}

function onPointerDownOutside(e: CustomEvent<{ originalEvent: PointerEvent }>): void {
  const target = e.detail.originalEvent.target as Node | null
  if (target && (root.value?.contains(target) ?? false)) e.preventDefault()
}
</script>

<template>
  <PopoverRoot :open="showList" :modal="false" @update:open="(v: boolean) => (v ? show() : hide())">
    <PopoverAnchor as-child>
      <div ref="root" class="relative">
        <input
          :id="id"
          ref="input"
          type="text"
          role="combobox"
          :name="name"
          :value="text"
          :placeholder="placeholder"
          :disabled="disabled"
          :readonly="readonly"
          :inputmode="inputmode"
          :autocomplete="autocomplete"
          :class="controlClass"
          aria-autocomplete="list"
          aria-haspopup="listbox"
          :aria-expanded="showList"
          :aria-controls="listId"
          :aria-activedescendant="activeId"
          :aria-required="required || undefined"
          :aria-invalid="invalid || undefined"
          :aria-describedby="describedby"
          :aria-label="ariaLabel"
          data-testid="ui-combobox-input"
          v-batas-karakter="maxChars"
          @input="onInput"
          @focus="emit('focus')"
          @keydown="onKeydown"
          @blur="emit('blur')"
        />
      </div>
    </PopoverAnchor>

    <PopoverPortal>
      <PopoverContent
        side="bottom"
        align="start"
        :side-offset="4"
        :avoid-collisions="!tetapDiBawah"
        class="z-[60] w-[var(--radix-popper-anchor-width)] min-w-40 rounded-v5-lg border border-v5-border bg-white p-1 text-body1 shadow-v5-glass-regular focus:outline-none"
        data-testid="ui-combobox-panel"
        @open-auto-focus.prevent
        @close-auto-focus.prevent
        @pointer-down-outside="onPointerDownOutside"
        @focus-outside.prevent
        @escape-key-down="hide"
      >
        <ul :id="listId" role="listbox" class="max-h-64 overflow-y-auto" :style="tetapDiBawah ? GAYA_TETAP_DI_BAWAH : undefined">
          <li
            v-for="(s, i) in daftar"
            :id="optionId(i)"
            :key="s.asal"
            role="option"
            :aria-selected="i === active ? 'true' : 'false'"
            :data-active="i === active || undefined"
            class="cursor-pointer select-none break-words rounded-lg px-3 py-2 text-slate-700"
            :class="i === active ? 'bg-brand-secondary' : ''"
            @mousedown.prevent
            @mousemove="active = i"
            @click="choose(s.teks, s.asal)"
          >
            <template v-if="s.ket">
              <span class="block truncate">{{ s.teks }}</span>
              <span class="block truncate text-caption text-v5-text-muted" data-testid="ui-combobox-keterangan">{{ s.ket }}</span>
            </template>
            <template v-else>{{ s.teks }}</template>
          </li>
        </ul>
      </PopoverContent>
    </PopoverPortal>
  </PopoverRoot>
</template>
