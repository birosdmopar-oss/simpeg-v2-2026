<script setup lang="ts">
/**
 * Kotak cari dengan saran dari server (CR-234, audit C Arsip B1–B4) — dipakai pemilih pegawai Arsip, Layanan
 * (`PegawaiPicker`), dan Konten (`PencarianPegawai`). Membungkus `UiCombobox` (role combobox/listbox, keyboard ↓/↑/Enter/
 * Esc/Tab) dengan gaya V5 Input · Search (ikon kaca pembesar, tinggi 38, radius 12, ring fokus), lalu menambah:
 *
 * - B1: kotak selebar wadah, bergaya (bukan input polos tanpa border/padding yang terpotong).
 * - B2: status di bawah kotak (`role="status"`, dirujuk `aria-describedby`): petunjuk minimal huruf, memuat, tidak ditemukan,
 *   galat. Kalimat bisa diganti pemanggil.
 * - B3: hasil server ditampilkan apa adanya (`saringLokal=false`), tidak disaring ulang dengan teks ketikan.
 * - B4: pilihan dipetakan lewat indeks saran (`pilih` UiCombobox). Teks yang persis sama dengan label saran (mis. ditempel)
 *   tetap dianggap memilih saran itu, sekali saja. Pemilihan label-persis ditunda ke microtask dan dibatalkan bila
 *   UiCombobox memancarkan `pilih(indeks)` pada giliran yang sama, sehingga indeks yang menang (label kembar, R1 C1).
 * - `kosongkan()` (defineExpose) mengosongkan kotak dari luar tanpa memasang ulang komponen (fokus tetap, R1 P1).
 * - CR-260: `keterangan` opsional per saran tampil sebagai baris kedua (mis. jabatan · unit), lewat UiCombobox `keterangan`.
 * - CR-262: dengan `tetapDiBawah`, saat daftar hasil terbuka halaman (wadah gulir terdekat) digulir secukupnya agar hingga
 *   `GULIR_HASIL` hasil pertama terlihat di bawah kotak, tanpa menggulir kotak cari keluar layar. Gulir halus, kecuali
 *   pengguna memilih `prefers-reduced-motion: reduce` (langsung). Bila kotak ada di dekat akhir halaman sehingga ruang gulir
 *   kurang, ruang kosong sementara ditambahkan di bawah konten (padding-bottom wadah) dan dilepas saat daftar tertutup.
 *
 * `cari(kata)` dipanggil setelah `minHuruf` huruf dan jeda `jeda` ms; jawaban usang (ketikan sudah berubah) diabaikan.
 * Memilih saran memancarkan `pilih(value, label)`; `kosongkanSetelahPilih` mengosongkan kotak (mode tambah-banyak).
 * Mengetik ulang setelah memilih memancarkan `ubah` agar pemanggil dapat melepas pilihan lama.
 */
import { Search } from 'lucide-vue-next'
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'

import UiCombobox from './UiCombobox.vue'
import { useTandaiIsian } from './dialogTutup'

export interface SaranServer {
  value: string
  label: string
  /** CR-260: baris kedua saran (opsional). */
  keterangan?: string
}

const props = withDefaults(
  defineProps<{
    cari: (kata: string) => Promise<SaranServer[]>
    /** Nama aksesibel kotak (label terlihat bila `labelTerlihat`). */
    label: string
    labelTerlihat?: boolean
    required?: boolean
    placeholder?: string
    disabled?: boolean
    invalid?: boolean
    minHuruf?: number
    jeda?: number
    kosongkanSetelahPilih?: boolean
    teksPetunjuk?: string
    teksMemuat?: string
    teksKosong?: string
    teksGalat?: string
    testid?: string
    /** CR-261: hasil selalu membuka ke bawah kotak (UiCombobox `tetapDiBawah`); bawaan false. */
    tetapDiBawah?: boolean
  }>(),
  {
    labelTerlihat: false,
    required: false,
    placeholder: 'Cari NIP atau nama pegawai (min. 3 huruf)',
    disabled: false,
    invalid: false,
    minHuruf: 3,
    jeda: 300,
    kosongkanSetelahPilih: false,
    teksPetunjuk: '',
    teksMemuat: 'Mencari...',
    teksKosong: 'Tidak ada hasil yang cocok.',
    teksGalat: 'Pencarian gagal. Coba lagi.',
    testid: 'ui-pencarian-server',
    tetapDiBawah: false,
  },
)

const emit = defineEmits<{ pilih: [value: string, label: string]; ubah: [] }>()
// CR-295: perubahan oleh pengguna menandai formulir modal "terisi/diubah" (tanpa peristiwa asli yang bisa ditangkap).
const tandaiIsian = useTandaiIsian()

const id = useId()
const akar = ref<HTMLElement | null>(null)
const teks = ref('')
const saran = ref<SaranServer[]>([])
const keadaan = ref<'diam' | 'petunjuk' | 'memuat' | 'kosong' | 'ada' | 'galat'>('diam')
let timer: ReturnType<typeof setTimeout> | undefined
let token = 0
/** Indeks saran dari teks label-persis yang menunggu microtask; -1 = tidak ada (R1 C1). */
let tundaPersis = -1

onBeforeUnmount(() => {
  clearTimeout(timer)
  lepasRuang()
})

const petunjuk = computed(() => props.teksPetunjuk || `Ketik minimal ${props.minHuruf} huruf.`)
const pesan = computed(() => {
  if (props.disabled) return ''
  switch (keadaan.value) {
    case 'petunjuk':
      return petunjuk.value
    case 'memuat':
      return props.teksMemuat
    case 'kosong':
      return props.teksKosong
    case 'galat':
      return props.teksGalat
    default:
      return ''
  }
})

async function jalankan(kata: string): Promise<void> {
  const saya = ++token
  try {
    const hasil = await props.cari(kata)
    if (saya !== token) return
    saran.value = hasil
    keadaan.value = hasil.length ? 'ada' : 'kosong'
  } catch {
    if (saya !== token) return
    saran.value = []
    keadaan.value = 'galat'
  }
}

function onInput(nilai: string): void {
  const persis = saran.value.findIndex((s) => s.label === nilai)
  if (persis >= 0) {
    teks.value = nilai
    tundaPersis = persis
    queueMicrotask(() => {
      if (tundaPersis === persis) onPilih(persis)
    })
    return
  }
  tundaPersis = -1
  teks.value = nilai
  emit('ubah')
  clearTimeout(timer)
  const kata = nilai.trim()
  if (kata.length < props.minHuruf) {
    token++
    saran.value = []
    keadaan.value = kata.length === 0 ? 'diam' : 'petunjuk'
    return
  }
  // R1 C2: jawaban permintaan sebelumnya tidak boleh menimpa status "memuat" ketikan baru.
  token++
  keadaan.value = 'memuat'
  timer = setTimeout(() => void jalankan(kata), props.jeda)
}

function onPilih(indeks: number): void {
  tundaPersis = -1
  const s = saran.value[indeks]
  if (!s) return
  tandaiIsian()
  emit('pilih', s.value, s.label)
  token++
  clearTimeout(timer)
  saran.value = []
  keadaan.value = 'diam'
  teks.value = props.kosongkanSetelahPilih ? '' : s.label
}

/** Kosongkan kotak dari luar (mis. induk melepas pilihan) tanpa memasang ulang komponen. */
function kosongkan(): void {
  token++
  tundaPersis = -1
  clearTimeout(timer)
  saran.value = []
  keadaan.value = 'diam'
  teks.value = ''
}
defineExpose({ kosongkan })

/** CR-262: jumlah hasil yang diusahakan terlihat saat daftar terbuka. */
const GULIR_HASIL = 6
/** Jarak aman (px) antara tepi wadah gulir dan kotak/daftar. */
const JARAK_TEPI = 8

function wadahGulir(el: HTMLElement): HTMLElement {
  for (let p = el.parentElement; p; p = p.parentElement) {
    const oy = getComputedStyle(p).overflowY
    if ((oy === 'auto' || oy === 'scroll') && p.scrollHeight > p.clientHeight) return p
  }
  return (document.scrollingElement as HTMLElement | null) ?? document.documentElement
}

/** Ruang gulir sementara (CR-262): elemen yang diberi padding-bottom dan nilai inline aslinya. */
let ruang: { el: HTMLElement; asli: string } | null = null

function tambahRuang(el: HTMLElement, px: number): void {
  lepasRuang()
  const kini = parseFloat(getComputedStyle(el).paddingBottom) || 0
  ruang = { el, asli: el.style.paddingBottom }
  el.style.paddingBottom = `${kini + Math.ceil(px)}px`
}

function lepasRuang(): void {
  if (!ruang) return
  ruang.el.style.paddingBottom = ruang.asli
  ruang = null
}

/** Gulir wadah agar kotak + hingga `GULIR_HASIL` hasil pertama terlihat (CR-262). */
function gulirAgarHasilTerlihat(): void {
  const el = akar.value
  const kotak = el?.querySelector('input')
  const daftar = document.getElementById(`${id}-list`)
  if (!el || !kotak || !daftar) return
  const opsi = Array.from(daftar.querySelectorAll<HTMLElement>('[role="option"]')).slice(0, GULIR_HASIL)
  if (!opsi.length) return
  const tinggiOpsi = opsi.reduce((n, o) => n + o.getBoundingClientRect().height, 0)
  const panel = daftar.parentElement
  const bingkai = panel ? panel.getBoundingClientRect().height - daftar.getBoundingClientRect().height : 0
  const rKotak = kotak.getBoundingClientRect()
  const wadah = wadahGulir(el)
  const halaman = wadah === document.scrollingElement || wadah === document.documentElement
  const atas = halaman ? 0 : wadah.getBoundingClientRect().top
  const bawah = halaman ? window.innerHeight : wadah.getBoundingClientRect().bottom
  const perluBawah = rKotak.bottom + 4 + Math.max(bingkai, 0) + tinggiOpsi
  const kurang = perluBawah - (bawah - JARAK_TEPI)
  // Kotak cari tetap terlihat: gulir paling banyak sampai kotak di tepi atas wadah.
  const geser = Math.min(kurang, rKotak.top - atas - JARAK_TEPI)
  if (geser <= 0) return
  const sisaGulir = wadah.scrollHeight - wadah.clientHeight - wadah.scrollTop
  if (geser > sisaGulir) tambahRuang(halaman ? document.body : wadah, geser - sisaGulir)
  const kurangiGerak = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true
  wadah.scrollBy({ top: geser, behavior: kurangiGerak ? 'auto' : 'smooth' })
}

watch(
  () => keadaan.value === 'ada' && saran.value.length,
  (terbuka) => {
    if (!terbuka) lepasRuang()
    if (!terbuka || !props.tetapDiBawah) return
    void nextTick(() => requestAnimationFrame(gulirAgarHasilTerlihat))
  },
)

const kelasKontrol = computed(() => [
  'block h-[2.375rem] w-full rounded-v5-md border pl-10 pr-3 text-[0.875rem] leading-[1.375rem] text-v5-text outline-none transition placeholder:text-v5-text-muted',
  props.invalid ? 'border-v5-error' : 'border-v5-border hover:border-v5-border-hover',
  props.disabled
    ? 'cursor-not-allowed bg-v5-disabled text-v5-text-disabled placeholder:text-v5-text-disabled'
    : props.invalid
      ? 'bg-white focus:ring-2 focus:ring-v5-error focus:ring-offset-2 focus:ring-offset-white'
      : 'bg-white focus:border-v5-blue focus:ring-2 focus:ring-v5-blue focus:ring-offset-2 focus:ring-offset-white',
])
</script>

<template>
  <div ref="akar" class="w-full" :data-testid="testid" :data-keadaan="keadaan">
    <label :for="id" :class="labelTerlihat ? 'mb-1 block text-[0.8125rem] leading-5 text-v5-text' : 'sr-only'">
      {{ label }}<span v-if="required" class="text-v5-error-strong" aria-hidden="true"> *</span>
    </label>
    <div class="relative">
      <Search class="pointer-events-none absolute left-3.5 top-1/2 z-10 h-4 w-4 -translate-y-1/2 text-v5-text-muted" aria-hidden="true" />
      <UiCombobox
        :id="id"
        :model-value="teks"
        :suggestions="saran.map((s) => s.label)"
        :keterangan="saran.map((s) => s.keterangan)"
        :saring-lokal="false"
        :tetap-di-bawah="tetapDiBawah"
        :placeholder="placeholder"
        :disabled="disabled"
        :invalid="invalid"
        :required="required"
        :control-class="kelasKontrol"
        :describedby="pesan ? `${id}-status` : undefined"
        inputmode="search"
        @update:model-value="onInput"
        @pilih="onPilih"
      />
    </div>
    <p
      :id="`${id}-status`"
      role="status"
      class="mt-1 min-h-5 text-[0.8125rem] leading-5"
      :class="keadaan === 'galat' ? 'text-v5-error-strong' : 'text-v5-text-muted'"
      :data-testid="`${testid}-status`"
    >
      {{ pesan }}
    </p>
  </div>
</template>
