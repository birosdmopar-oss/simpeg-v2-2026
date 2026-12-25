<script setup lang="ts">
/**
 * Kolom unggah berkas bergaya input (§4.1.6, Gambar 22): ikon berkas + "Unggah berkas", lalu petunjuk jenis berkas
 * yang diperbolehkan dan batas ukuran di bawahnya (teks Bahasa Indonesia sejak CR-150). Validasi ekstensi & ukuran dilakukan di sini (UX) — validasi
 * yang mengikat tetap di backend (B-18). Memakai <input type="file"> asli supaya bisa dioperasikan keyboard.
 * Berkas juga bisa diseret-lepas ke kolom; berkas yang lolos ditampilkan pratinjaunya (gambar = gambar kecil, selain
 * itu nama + ukuran) — CR-049 D-F6. Pesan tolak jenis/ukuran tetap sama untuk pilih maupun seret.
 *
 * CR-229 (aditif, P8 fondasi V5 Fase 3; Figma "Upload Dokumen · Semua State" `2437:34817`): `appearance="dropzone"` =
 * kotak putus-putus ber-tombol pil "Pilih berkas"; berkas terpilih tampil sebagai kartu bergaris (nama + ukuran) dengan
 * tombol "Hapus" untuk mengosongkan pilihan; galat jenis/ukuran = kotak merah putus-putus berikon + pesan. Input file asli
 * tetap menutupi area (klik / Enter / Spasi membuka pemilih; kartu terpilih bisa diklik untuk mengganti berkas). Galat
 * ditautkan ke input lewat `aria-describedby`. Tanpa prop ini tampilan lama tidak berubah.
 * CR-229 R1: kartu berkas terpilih juga memberi umpan balik saat berkas baru diseret (garis putus-putus + "Lepaskan berkas
 * di sini" menggantikan ukuran), karena melepas berkas di situ mengganti pilihan.
 * CR-281 (aditif; Figma Fase 5 C-02 "Unggah Berkas"): `appearance="tombol"` = kotak setinggi isian V5 dengan segmen
 * "Pilih File" berikon klip di kiri dan nama berkas (atau "Belum ada file dipilih") di kanan. Input file asli tetap
 * menutupi kotak, jadi klik / Enter / Spasi, seret-lepas, dan validasi sama dengan bawaan. R1: tanpa kartu pratinjau (nama
 * berkas sudah di kotak) dan teks nama berkas ikut `aria-describedby`.
 * CR-368 (aditif; Figma Halo Simpeg): `appearance="pil"` = tombol pil "Lampirkan" berikon klip untuk baris aksi (label hanya
 * untuk pembaca layar); nama berkas terpilih tampil di sampingnya dengan tombol "Hapus".
 * CR-396 (U-37): `error` = pesan galat dari form/server ("… wajib diunggah.", berkas ditolak): tampil di bawah kotak, kotaknya ikut
 * merah, dan ditautkan ke input. Galat jenis/ukuran milik komponen didahulukan. `invalid` = hanya tanda merah (pesannya sudah
 * tampil di tempat lain). Gambar yang tidak bisa dibuka memakai ikon aplikasi, bukan ikon rusak bawaan browser. Label yang
 * diakhiri " *" memakai bintang merah seperti isian wajib lain.
 *
 * Reusable.
 */
import { batasUnggahMb } from '@/shared/batasUnggah'
import { CircleAlert, File as FileIcon, FileText, ImageOff, Paperclip, Upload } from 'lucide-vue-next'
import { computed, onBeforeUnmount, ref, useId } from 'vue'

import { fileExtension, fileExtensionError } from '@/shared/utils/fileExtension'
import { useTandaiIsian } from './dialogTutup'

const props = withDefaults(
  defineProps<{
    label: string
    /** Ekstensi tanpa titik, huruf kecil. */
    allowed: string[]
    maxMb?: number
    /** Baris pertama petunjuk, mis. "Berkas yang diunggah Arsip status". */
    hint?: string
    disabled?: boolean
    /** CR-368: label hanya untuk pembaca layar (label visual disediakan baris form). */
    labelHidden?: boolean
    /** CR-229: `dropzone` = tampilan Uploader V5 (Figma `2437:34817`). */
    appearance?: 'default' | 'dropzone' | 'tombol' | 'pil'
    /** CR-396: pesan galat dari form atau server untuk berkas ini. */
    error?: string
    /** CR-396: `data-testid` pesan `error`. */
    errorTestid?: string
    /** CR-396: tandai kotak merah tanpa pesan (pesan sudah tampil di tempat lain). */
    invalid?: boolean
  }>(),
  { hint: '', disabled: false, labelHidden: false, appearance: 'default', error: '', errorTestid: undefined, invalid: false },
)

const emit = defineEmits<{ change: [file: File | null] }>()
// CR-295: perubahan oleh pengguna menandai formulir modal "terisi/diubah" (tanpa peristiwa asli yang bisa ditangkap).
const tandaiIsian = useTandaiIsian()

const id = useId()
const input = ref<HTMLInputElement | null>(null)
const fileName = ref('')
const fileSize = ref(0)
/** Galat jenis/ukuran yang ditemukan komponen ini. */
const galatBerkas = ref('')
const seret = ref(false)
const pratinjau = ref<string | null>(null)
const pdf = ref(false)
/** CR-396: berkas bernama gambar tetapi isinya tidak bisa ditampilkan browser. */
const gambarRusak = ref(false)

const maksMb = computed(() => props.maxMb ?? batasUnggahMb.value)
const accept = computed(() => props.allowed.map((ext) => `.${ext}`).join(','))
const dropzone = computed(() => props.appearance === 'dropzone')
const tombol = computed(() => props.appearance === 'tombol')
const pil = computed(() => props.appearance === 'pil')
const pesanGalat = computed(() => galatBerkas.value || props.error)
const galat = computed(() => pesanGalat.value !== '' || props.invalid)
const wajib = computed(() => props.label.endsWith(' *'))
const teksLabel = computed(() => (wajib.value ? props.label.slice(0, -2) : props.label))
/**
 * Id teks yang menjelaskan input. CR-281 R1: pada mode `tombol`, teks nama berkas ("Belum ada file dipilih" / nama berkas)
 * ikut dibacakan, karena teks bawaan pemilih berkas peramban tersembunyi; mode lain tidak berubah.
 */
const dijelaskan = computed(() => [pesanGalat.value ? `${id}-error` : '', tombol.value || (pil.value && fileName.value) ? `${id}-nama` : '', `${id}-hint`].filter((x) => x !== '').join(' '))

function lepasPratinjau(): void {
  if (pratinjau.value) URL.revokeObjectURL(pratinjau.value)
  pratinjau.value = null
  gambarRusak.value = false
}

function onGambarRusak(): void {
  lepasPratinjau()
  gambarRusak.value = true
}
onBeforeUnmount(lepasPratinjau)

/** Ukuran manusiawi (KB/MB, koma desimal). */
function ukuran(bytes: number): string {
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`
}

function proses(file: File | null): void {
  galatBerkas.value = ''
  lepasPratinjau()
  pdf.value = false

  if (!file) {
    fileName.value = ''
    emit('change', null)
    return
  }

  const salahJenis = fileExtensionError(file.name, props.allowed)
  if (salahJenis !== null) {
    galatBerkas.value = salahJenis
  } else if (file.size > maksMb.value * 1024 * 1024) {
    galatBerkas.value = `Ukuran berkas melebihi ${maksMb.value} MB.`
  }

  if (galatBerkas.value) {
    if (input.value) input.value.value = ''
    fileName.value = ''
    emit('change', null)
    return
  }

  fileName.value = file.name
  const ext = fileExtension(file.name)
  fileSize.value = file.size
  pdf.value = ext === 'pdf'
  if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext) && typeof URL.createObjectURL === 'function') {
    pratinjau.value = URL.createObjectURL(file)
  }
  tandaiIsian()
  emit('change', file)
}

function onPick(event: Event): void {
  proses((event.target as HTMLInputElement).files?.[0] ?? null)
}

function onDrop(event: DragEvent): void {
  seret.value = false
  if (props.disabled) return
  const file = event.dataTransfer?.files?.[0]
  if (file) proses(file)
}

/** CR-229 (dropzone): kosongkan pilihan berkas lewat tombol "Hapus" pada kartu terpilih; fokus kembali ke kolom. */
function hapus(): void {
  if (input.value) input.value.value = ''
  proses(null)
  input.value?.focus()
}
</script>

<template>
  <div>
    <label :for="id" :class="pil || labelHidden ? 'sr-only' : 'mb-1 block text-body2 font-medium text-slate-700'"
      >{{ teksLabel }}<span v-if="wajib" class="text-danger-strong"> *</span></label
    >

    <div
      class="relative"
      :class="pil ? 'inline-block align-middle' : ''"
      data-testid="file-dropzone"
      :data-appearance="appearance"
      @dragenter.prevent="seret = !disabled"
      @dragover.prevent="seret = !disabled"
      @dragleave.prevent="seret = false"
      @drop.prevent="onDrop"
    >
      <input
        :id="id"
        ref="input"
        type="file"
        class="peer absolute inset-0 h-full w-full cursor-pointer opacity-0 disabled:cursor-not-allowed"
        :accept="accept"
        :disabled="disabled"
        :aria-describedby="dijelaskan"
        :aria-invalid="galat ? true : undefined"
        @change="onPick"
      />

      <!-- CR-281 tombol "Pilih File" di kiri (Figma C-02). -->
      <div
        v-if="tombol"
        class="flex h-[2.375rem] items-stretch overflow-hidden rounded-v5-md border bg-white text-[0.875rem] leading-5 transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
        :class="[galat ? 'border-danger' : seret ? 'border-dashed border-brand-tertiary bg-brand-tertiary/5' : 'border-v5-border', disabled ? 'opacity-60' : '']"
        data-ui="file-tombol"
      >
        <span class="inline-flex shrink-0 items-center gap-1.5 bg-v5-disabled px-3.5 font-medium text-v5-text" aria-hidden="true" data-ui="file-pilih">
          <Paperclip class="h-4 w-4" />
          Pilih File
        </span>
        <span :id="`${id}-nama`" class="flex min-w-0 flex-1 items-center px-3" data-ui="file-nama">
          <span class="truncate" :class="fileName && !seret ? 'text-v5-text' : 'text-v5-text-muted'">{{ seret ? 'Lepaskan berkas di sini' : fileName || 'Belum ada file dipilih' }}</span>
        </span>
      </div>

      <!-- CR-368 tombol pil "Lampirkan". -->
      <span
        v-else-if="pil"
        class="inline-flex h-[2.375rem] items-center gap-2 rounded-full px-4 text-[0.875rem] font-medium text-v5-text transition peer-hover:bg-v5-secondary-hover peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
        :class="[seret ? 'bg-brand-secondary' : 'bg-v5-disabled', galat ? 'border border-danger' : '', disabled ? 'opacity-60' : '']"
        aria-hidden="true"
        data-ui="file-pil"
      >
        <Paperclip class="h-4 w-4" />
        {{ seret ? 'Lepaskan di sini' : 'Lampirkan' }}
      </span>

      <!-- Tampilan lama (bawaan). -->
      <div
        v-else-if="!dropzone"
        class="flex h-11 items-center gap-2 rounded-lg border bg-white px-3 text-body1 transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary/40"
        :class="[
          galat ? 'border-danger' : seret ? 'border-dashed border-brand-tertiary bg-brand-tertiary/5' : 'border-slate-300',
          disabled ? 'bg-slate-100' : '',
        ]"
      >
        <Upload v-if="seret" class="h-4 w-4 shrink-0 text-brand-tertiary" aria-hidden="true" />
        <FileIcon v-else class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
        <span class="truncate" :class="fileName ? 'text-slate-900' : 'text-slate-400'">
          {{ seret ? 'Lepaskan berkas di sini' : fileName || 'Unggah berkas atau seret berkas ke sini' }}
        </span>
      </div>

      <!-- CR-229 dropzone V5: kartu berkas terpilih. -->
      <div
        v-else-if="fileName"
        class="flex items-center gap-3 rounded-v5-md border px-4 py-3 transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
        :class="seret ? 'border-dashed border-brand-tertiary bg-brand-tertiary/5' : galat ? 'border-danger bg-white' : 'border-brand-tertiary/50 bg-white'"
        :data-seret="seret || undefined"
        data-testid="file-preview"
      >
        <img v-if="pratinjau" :src="pratinjau" alt="Pratinjau berkas terpilih" class="h-10 w-10 shrink-0 rounded object-cover" @error="onGambarRusak" />
        <ImageOff v-else-if="gambarRusak" class="h-6 w-6 shrink-0 text-v5-text-muted" aria-hidden="true" data-testid="file-gambar-rusak" />
        <FileText v-else class="h-6 w-6 shrink-0" :class="pdf ? 'text-danger' : 'text-brand-primary'" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-[0.875rem] font-medium leading-5 text-v5-text">{{ fileName }}</p>
          <p class="text-[0.75rem] leading-4" :class="seret ? 'font-medium text-brand-tertiary' : 'text-v5-text-muted'">
            {{ seret ? 'Lepaskan berkas di sini' : ukuran(fileSize) }}
          </p>
        </div>
        <button
          type="button"
          class="relative z-10 shrink-0 rounded-full px-3 py-1 text-[0.8125rem] font-semibold text-brand-primary transition hover:bg-brand-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="disabled"
          :aria-label="`Hapus berkas ${fileName}`"
          data-testid="file-hapus"
          @click="hapus"
        >
          Hapus
        </button>
      </div>

      <!-- CR-229 dropzone V5: kosong / seret / galat. -->
      <div
        v-else
        class="flex flex-col items-center gap-2 rounded-v5-md border border-dashed px-4 py-5 text-center transition peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tertiary peer-focus-visible:ring-offset-2"
        :class="[
          galat ? 'border-danger bg-danger-soft' : seret ? 'border-brand-tertiary bg-brand-tertiary/5' : 'border-brand-tertiary/50 bg-white',
          disabled ? 'opacity-60' : '',
        ]"
      >
        <span v-if="galat" class="grid h-9 w-9 place-items-center rounded-full bg-white text-danger" aria-hidden="true">
          <CircleAlert class="h-5 w-5" />
        </span>
        <p class="text-[0.875rem] font-medium leading-5 text-v5-text">
          {{ seret ? 'Lepaskan berkas di sini' : 'Unggah berkas atau seret berkas ke sini' }}
        </p>
        <span
          v-if="!galat"
          class="rounded-full bg-v5-disabled px-4 py-1.5 text-[0.8125rem] font-medium text-v5-text"
          aria-hidden="true"
          data-ui="file-pilih"
          >Pilih berkas</span
        >
      </div>
    </div>

    <span v-if="pil && fileName" class="ml-2 inline-flex max-w-full items-center gap-1 align-middle text-[0.8125rem] leading-5">
      <span :id="`${id}-nama`" class="max-w-[12rem] truncate text-v5-text" data-ui="file-nama">{{ fileName }}</span>
      <button
        type="button"
        class="shrink-0 rounded-full px-2 py-0.5 font-semibold text-brand-primary transition hover:bg-brand-secondary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="disabled"
        :aria-label="`Hapus berkas ${fileName}`"
        data-testid="file-hapus"
        @click="hapus"
      >
        Hapus
      </button>
    </span>

    <p v-if="pesanGalat" :id="`${id}-error`" class="mt-1 text-caption text-danger" role="alert" :data-testid="galatBerkas ? undefined : errorTestid">{{ pesanGalat }}</p>
    <!-- CR-281 R1: mode `tombol` tanpa kartu pratinjau (Figma C-02 "Berkas dipilih" 2823:133963): nama berkas sudah ada di kotak. -->
    <div v-if="fileName && !dropzone && !tombol && !pil" class="mt-2 flex items-center gap-3 rounded-lg border border-slate-200 p-2" data-testid="file-preview">
      <img v-if="pratinjau" :src="pratinjau" alt="Pratinjau berkas terpilih" class="h-14 w-14 rounded object-cover" @error="onGambarRusak" />
      <ImageOff v-else-if="gambarRusak" class="h-8 w-8 shrink-0 text-slate-400" aria-hidden="true" data-testid="file-gambar-rusak" />
      <FileText v-else class="h-8 w-8 shrink-0" :class="pdf ? 'text-danger' : 'text-slate-400'" aria-hidden="true" />
      <div class="min-w-0 text-body2">
        <p class="truncate font-medium text-slate-800">{{ fileName }}</p>
        <p class="text-caption text-slate-500">{{ ukuran(fileSize) }}</p>
      </div>
    </div>
    <div :id="`${id}-hint`" class="mt-1 space-y-0.5 text-[0.75rem] leading-4 text-v5-text-secondary">
      <p v-if="hint">{{ hint }}</p>
      <p>
        Jenis berkas yang diperbolehkan <strong class="font-semibold">{{ allowed.join(', ') }}</strong>
      </p>
      <p>
        Ukuran berkas maks. <strong class="font-semibold">{{ maksMb }} MB</strong>
      </p>
    </div>
  </div>
</template>
