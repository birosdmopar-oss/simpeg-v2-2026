<script setup lang="ts">
/**
 * Editor teks sederhana (Q7-10, PRD Fase 7 v2.0 §5.5): subjudul, tebal, miring, kutipan, daftar, tautan — tanpa pustaka
 * rich-text. CR-398 (Figma `3320:412657`): toolbar menyatu dengan kotak tulis, tombol Subjudul dan Kutipan.
 * `v-model` = HTML terbatas (`p, br, strong, em, ul, ol, li, a, h2, blockquote`); server tetap membersihkan ulang. Penulisan di textarea
 * memakai format ringan (**tebal**, *miring*, "- butir", "## subjudul", "> kutipan", [teks](https://…)), tombol toolbar membungkus pilihan.
 * Aksesibel: toolbar `role="toolbar"` dengan label, tombol ber-aria-label, textarea ber-label; pratinjau hasil bersih.
 */
import { Bold, Heading, Italic, Link2, List, ListOrdered, Quote } from 'lucide-vue-next'
import { computed, nextTick, ref, useId, watch, type Component } from 'vue'

import { bersihkanHtml, htmlKeMarkup, markupKeHtml } from './teksSederhana'

const props = withDefaults(
  defineProps<{
    modelValue?: string
    label?: string
    disabled?: boolean
    invalid?: boolean
    /** CR-389: tanda wajib merah seperti isian lain. */
    required?: boolean
    describedBy?: string
    rows?: number
    placeholder?: string
  }>(),
  { modelValue: '', label: 'Isi', disabled: false, invalid: false, required: false, describedBy: undefined, rows: 8, placeholder: '' },
)

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const id = useId()
const area = ref<HTMLTextAreaElement | null>(null)
const teks = ref(htmlKeMarkup(props.modelValue))

const pratinjau = computed(() => bersihkanHtml(markupKeHtml(teks.value)))

watch(
  () => props.modelValue,
  (v) => {
    if (v !== markupKeHtml(teks.value)) teks.value = htmlKeMarkup(v)
  },
)

function perbarui(nilai: string): void {
  teks.value = nilai
  emit('update:modelValue', markupKeHtml(nilai))
}

function onInput(e: Event): void {
  perbarui((e.target as HTMLTextAreaElement).value)
}

async function ganti(awal: number, akhir: number, sisip: string, kursorAwal: number, kursorAkhir: number): Promise<void> {
  const a = teks.value
  perbarui(a.slice(0, awal) + sisip + a.slice(akhir))
  await nextTick()
  area.value?.focus()
  area.value?.setSelectionRange(awal + kursorAwal, awal + kursorAkhir)
}

function bungkus(awalan: string, akhiran: string, contoh: string): void {
  const el = area.value
  if (!el || props.disabled) return
  const s = el.selectionStart
  const e = el.selectionEnd
  const dipilih = teks.value.slice(s, e) || contoh
  void ganti(s, e, `${awalan}${dipilih}${akhiran}`, awalan.length, awalan.length + dipilih.length)
}

/**
 * Baris kosong di antara paragraf terpilih tidak ikut ditandai (CR-401). `rapat` (CR-402, daftar): baris kosong di antara
 * butir dibuang supaya tetap satu daftar bernomor urut; yang di tepi pilihan dibiarkan agar tidak menyatu dengan teks lain.
 */
function awaliBaris(contoh: string, awalan: (i: number) => string, rapat = false): void {
  const el = area.value
  if (!el || props.disabled) return
  const awalBaris = teks.value.lastIndexOf('\n', el.selectionStart - 1) + 1
  const akhirIdx = teks.value.indexOf('\n', el.selectionEnd)
  const akhirBaris = akhirIdx === -1 ? teks.value.length : akhirIdx
  const pilihan = teks.value.slice(awalBaris, akhirBaris)
  const baris = (pilihan.trim() === '' ? contoh + pilihan : pilihan).split('\n')
  const berisi = baris.map((l) => l.trim() !== '')
  const [awal, akhir] = [berisi.indexOf(true), berisi.lastIndexOf(true)]
  let urut = 0
  const hasil = baris
    .filter((_, i) => !rapat || berisi[i] || i < awal || i > akhir)
    .map((l) => (l.trim() === '' ? '' : awalan(urut++) + l.replace(/^(- |\d+\. |## |> )/, '')))
    .join('\n')
  void ganti(awalBaris, akhirBaris, hasil, 0, hasil.length)
}

function tautan(): void {
  const el = area.value
  if (!el || props.disabled) return
  const s = el.selectionStart
  const e = el.selectionEnd
  const dipilih = teks.value.slice(s, e) || 'teks'
  const hasil = `[${dipilih}](https://)`
  void ganti(s, e, hasil, dipilih.length + 3, hasil.length - 1)
}

const aksi: { kode: string; label: string; ikon: Component; pisah?: boolean; jalan: () => void }[] = [
  { kode: 'subjudul', label: 'Subjudul', ikon: Heading, jalan: () => awaliBaris('Subjudul', () => '## ') },
  { kode: 'tebal', pisah: true, label: 'Tebal', ikon: Bold, jalan: () => bungkus('**', '**', 'teks tebal') },
  { kode: 'miring', label: 'Miring', ikon: Italic, jalan: () => bungkus('*', '*', 'teks miring') },
  { kode: 'kutipan', pisah: true, label: 'Kutipan', ikon: Quote, jalan: () => awaliBaris('kutipan', () => '> ') },
  { kode: 'daftar', label: 'Daftar', ikon: List, jalan: () => awaliBaris('butir', () => '- ', true) },
  { kode: 'daftar-nomor', label: 'Daftar bernomor', ikon: ListOrdered, jalan: () => awaliBaris('butir', (i) => `${i + 1}. `, true) },
  { kode: 'tautan', pisah: true, label: 'Tautan', ikon: Link2, jalan: tautan },
]
</script>

<template>
  <div class="flex flex-col gap-2" data-testid="teks-sederhana">
    <label :for="id" class="text-[0.8125rem] font-medium leading-5 text-v5-text">{{ label }}<span v-if="required" class="text-danger"> *</span></label>
    <div
      class="overflow-hidden rounded-v5-md border bg-white focus-within:ring-2 focus-within:ring-brand-tertiary focus-within:ring-offset-2"
      :class="invalid ? 'border-danger' : 'border-v5-border'"
    >
      <div role="toolbar" :aria-label="`Format ${label}`" class="flex flex-wrap items-center gap-0.5 border-b border-v5-border-subtle bg-slate-50 p-1.5">
        <template v-for="a in aksi" :key="a.kode">
          <span v-if="a.pisah" class="h-[1.125rem] w-px bg-v5-border" aria-hidden="true" />
          <button
            type="button"
            class="inline-flex h-8 w-8 items-center justify-center rounded-md text-v5-text-secondary hover:bg-brand-primary/10 hover:text-brand-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-tertiary disabled:cursor-not-allowed disabled:opacity-50"
            :aria-label="a.label"
            :data-aksi="a.kode"
            :disabled="disabled"
            @click="a.jalan"
          >
            <component :is="a.ikon" class="h-4 w-4" aria-hidden="true" />
          </button>
        </template>
      </div>
      <textarea
        :id="id"
        ref="area"
        class="block w-full bg-transparent p-3 text-[0.875rem] leading-[1.375rem] text-v5-text outline-none placeholder:text-v5-text-muted disabled:bg-slate-100"
        :rows="rows"
        :value="teks"
        :disabled="disabled"
        :placeholder="placeholder"
        :aria-invalid="invalid || undefined"
        :aria-required="required || undefined"
        :aria-describedby="describedBy"
        @input="onInput"
      />
    </div>
    <div v-if="pratinjau" class="rounded-xl bg-slate-50 p-3 text-body1 text-slate-800" data-testid="teks-sederhana-pratinjau">
      <span class="mb-1 block text-body2 font-medium text-slate-500">Pratinjau</span>
      <!-- eslint-disable-next-line vue/no-v-html -- HTML sudah dibersihkan ke whitelist (bersihkanHtml) -->
      <div class="teks-sederhana" v-html="pratinjau" />
    </div>
  </div>
</template>

<style scoped>
.teks-sederhana :deep(ul) {
  list-style: disc;
  padding-left: 1.25rem;
}
.teks-sederhana :deep(ol) {
  list-style: decimal;
  padding-left: 1.25rem;
}
.teks-sederhana :deep(* + p),
.teks-sederhana :deep(* + ul),
.teks-sederhana :deep(* + ol),
.teks-sederhana :deep(* + h2),
.teks-sederhana :deep(* + blockquote) {
  margin-top: 0.5rem;
}
.teks-sederhana :deep(h2) {
  font-size: 1.0625rem;
  font-weight: 600;
}
.teks-sederhana :deep(blockquote) {
  border-left: 3px solid theme('colors.brand.primary.DEFAULT');
  padding-left: 0.625rem;
  font-style: italic;
  color: theme('colors.v5.text.muted');
}
.teks-sederhana :deep(a) {
  text-decoration: underline;
}
</style>
