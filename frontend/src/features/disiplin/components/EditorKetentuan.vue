<script setup lang="ts">
/**
 * Editor ketentuan yang dilanggar (Tahap 3, PRD §7.6; prototipe v28 `ketHtml`, `ketDiktum`): butir terpilih sebagai chip
 * dengan tombol hapus berlabel, chip saran Tabel 1 SK Sesmen 116/2026 (PNS: PP 94/2021; PPPK: Permenparekraf 10/2024 Ps 4),
 * "Tambah ketentuan lain" (peraturan, pasal, ayat, huruf, angka — `angka` DBV-504) dan rumusan diktum yang ikut berubah.
 *
 * - Perubahan langsung tampil (daftar lokal) lalu dikirim utuh lewat `ubah`; induk menyimpan (PATCH `ketentuan`).
 * - Keyboard (AC-D06.3): Tab berpindah antar chip/tombol, Enter di kolom "Tambah ketentuan lain" menambah butir, tombol ×
 *   berlabel "Hapus <ketentuan>"; sesudah menghapus, fokus pindah ke chip berikutnya (atau kolom Pasal).
 */
import { computed, nextTick, ref, watch } from 'vue'

import { UiButton, UiChip, UiNotice, UiSelect, UiTextField } from '@/shared/ui'

import {
  CATATAN_BEBERAPA_KETENTUAN,
  CATATAN_POLA_LAINNYA,
  CATATAN_SARAN_PNS,
  CATATAN_SARAN_PPPK,
  MAKS_KETENTUAN,
  PERATURAN,
  POLA_LAINNYA,
} from '../constants'
import { diktumKetentuan, kunciKetentuan, labelKetentuan } from '../kasus'
import type { Ketentuan, Peraturan, SaranKetentuan } from '../types'

const POLA_BUTIR = /^[0-9A-Za-z]{1,10}$/

const props = defineProps<{
  ketentuan: Ketentuan[]
  saran: SaranKetentuan[]
  jenisAsn: string
  polaUtama: number | null
  catatanTabel: string | null
  /** Galat server `errors.ketentuan`. */
  galat?: string
  disabled?: boolean
}>()

const emit = defineEmits<{ ubah: [ketentuan: Ketentuan[]] }>()

const daftar = ref<Ketentuan[]>([])
watch(
  () => props.ketentuan,
  (k) => {
    daftar.value = k.map((x) => ({ ...x }))
  },
  { immediate: true },
)

const kunciDipilih = computed(() => new Set(daftar.value.map(kunciKetentuan)))
const saranTersisa = computed(() => props.saran.filter((s) => !kunciDipilih.value.has(kunciKetentuan(s))))
const diktum = computed(() => diktumKetentuan(daftar.value))
const penuh = computed(() => daftar.value.length >= MAKS_KETENTUAN)

function ubah(baru: Ketentuan[]): void {
  daftar.value = baru
  emit('ubah', baru)
}

function tambahSaran(s: SaranKetentuan): void {
  if (penuh.value) return
  ubah([...daftar.value, { peraturan: s.peraturan, pasal: s.pasal, ayat: s.ayat, huruf: s.huruf, angka: s.angka }])
}

const wadah = ref<HTMLElement | null>(null)

async function hapus(i: number): Promise<void> {
  ubah(daftar.value.filter((_, j) => j !== i))
  await nextTick()
  const tombol = wadah.value?.querySelectorAll<HTMLButtonElement>('[data-ui="chip-remove"]') ?? []
  const tujuan = tombol[Math.min(i, tombol.length - 1)]
  if (tujuan) tujuan.focus()
  else wadah.value?.querySelector<HTMLInputElement>('[data-testid="disiplin-ket-pasal"] input')?.focus()
}

// Tambah ketentuan lain
const peraturanBawaan = (): Peraturan => (props.jenisAsn === 'PPPK' ? 'Permenparekraf 10/2024' : 'PP 94/2021')
const baru = ref({ peraturan: peraturanBawaan() as string, pasal: '', ayat: '', huruf: '', angka: '' })
const galatBaru = ref('')
const opsiPeraturan = PERATURAN.map((p) => ({ value: p, label: p }))

/** Enter di kolom teks "Tambah ketentuan lain" menambah butir (pemilih peraturan & tombol tetap memakai Enter-nya sendiri). */
function enterTambah(e: KeyboardEvent): void {
  const t = e.target as HTMLElement | null
  if (!(t instanceof HTMLInputElement) || t.getAttribute('role') === 'combobox') return
  e.preventDefault()
  tambahManual()
}

function tambahManual(): void {
  galatBaru.value = ''
  const b = { pasal: baru.value.pasal.trim(), ayat: baru.value.ayat.trim(), huruf: baru.value.huruf.trim(), angka: baru.value.angka.trim() }
  if (b.pasal === '') {
    galatBaru.value = 'Pasal wajib diisi.'
    return
  }
  if (Object.values(b).some((v) => v !== '' && !POLA_BUTIR.test(v))) {
    galatBaru.value = 'Pasal, ayat, huruf, dan angka hanya huruf atau angka, paling banyak 10 karakter.'
    return
  }
  if (penuh.value) {
    galatBaru.value = `Ketentuan maksimal ${MAKS_KETENTUAN} butir.`
    return
  }
  const butir: Ketentuan = {
    peraturan: baru.value.peraturan as Peraturan,
    pasal: b.pasal,
    ayat: b.ayat || null,
    huruf: b.huruf || null,
    angka: b.angka || null,
  }
  if (kunciDipilih.value.has(kunciKetentuan(butir))) {
    galatBaru.value = 'Ketentuan ini sudah ada di daftar.'
    return
  }
  ubah([...daftar.value, butir])
  baru.value = { ...baru.value, pasal: '', ayat: '', huruf: '', angka: '' }
}
</script>

<template>
  <div ref="wadah" class="flex flex-col gap-4" data-testid="disiplin-ketentuan">
    <h3 id="disiplin-ket-judul" class="text-sm font-semibold text-slate-900">Ketentuan yang dilanggar</h3>

    <ul v-if="daftar.length" class="flex flex-wrap gap-2" aria-labelledby="disiplin-ket-judul" data-testid="disiplin-ket-dipilih">
      <li v-for="(k, i) in daftar" :key="kunciKetentuan(k)">
        <UiChip
          :label="`${labelKetentuan(k)} · ${k.peraturan}`"
          :remove-label="`Hapus ${labelKetentuan(k)} ${k.peraturan}`"
          :disabled="disabled"
          :testid="`disiplin-ket-${i}`"
          @remove="hapus(i)"
        />
      </li>
    </ul>
    <p v-else class="text-sm text-slate-500" data-testid="disiplin-ket-kosong">Belum ada ketentuan dipilih.</p>
    <p v-if="galat" class="text-sm text-red-700" role="alert" data-testid="disiplin-ket-galat">{{ galat }}</p>

    <div v-if="daftar.length" class="rounded-lg bg-slate-50 px-4 py-3 text-sm">
      <p class="font-medium text-slate-700">Rumusan untuk diktum keputusan</p>
      <p class="text-slate-900" aria-live="polite" data-testid="disiplin-ket-diktum">{{ diktum }}</p>
    </div>
    <UiNotice v-if="daftar.length > 1" tone="info" data-testid="disiplin-ket-beberapa">{{ CATATAN_BEBERAPA_KETENTUAN }}</UiNotice>

    <UiNotice v-if="polaUtama === POLA_LAINNYA" tone="info" data-testid="disiplin-ket-pola-lainnya">{{ CATATAN_POLA_LAINNYA }}</UiNotice>
    <div v-else-if="polaUtama !== null" class="flex flex-col gap-2" data-testid="disiplin-ket-saran">
      <p id="disiplin-ket-saran-judul" class="text-sm font-medium text-slate-700">
        Saran dari Tabel 1 SK Sesmen 116/2026 untuk pola {{ polaUtama }}
      </p>
      <div v-if="saranTersisa.length" class="flex flex-wrap gap-2" role="group" aria-labelledby="disiplin-ket-saran-judul">
        <UiButton
          v-for="s in saranTersisa"
          :key="kunciKetentuan(s)"
          variant="secondary"
          appearance="outline"
          size="sm"
          :disabled="disabled || penuh"
          :aria-label="`Tambah ${s.label} ${s.peraturan}`"
          :data-testid="`disiplin-ket-saran-${s.pasal}-${s.ayat ?? ''}-${s.huruf ?? ''}`"
          @click="tambahSaran(s)"
        >
          + {{ s.label }}
        </UiButton>
      </div>
      <p v-else class="text-xs text-slate-500">Semua saran sudah dipilih.</p>
      <p class="text-xs text-slate-500" data-testid="disiplin-ket-saran-catatan">
        {{ jenisAsn === 'PPPK' ? CATATAN_SARAN_PPPK : CATATAN_SARAN_PNS }}<template v-if="catatanTabel"> {{ catatanTabel }}</template>
      </p>
    </div>

    <div class="flex flex-col gap-2" role="group" aria-labelledby="disiplin-ket-tambah-judul" @keydown.enter="enterTambah">
      <p id="disiplin-ket-tambah-judul" class="text-sm font-medium text-slate-700">Tambah ketentuan lain</p>
      <div class="grid items-end gap-3 sm:grid-cols-[minmax(0,2fr)_repeat(4,minmax(0,1fr))_auto]">
        <UiSelect v-model="baru.peraturan" :options="opsiPeraturan" label="Peraturan" :disabled="disabled" data-testid="disiplin-ket-peraturan" />
        <UiTextField v-model="baru.pasal" label="Pasal" :max-chars="10" :disabled="disabled" data-testid="disiplin-ket-pasal" />
        <UiTextField v-model="baru.ayat" label="Ayat" :max-chars="10" :disabled="disabled" data-testid="disiplin-ket-ayat" />
        <UiTextField v-model="baru.huruf" label="Huruf" :max-chars="10" :disabled="disabled" data-testid="disiplin-ket-huruf" />
        <UiTextField v-model="baru.angka" label="Angka" :max-chars="10" :disabled="disabled" data-testid="disiplin-ket-angka" />
        <UiButton variant="secondary" appearance="outline" :disabled="disabled || penuh" data-testid="disiplin-ket-tambah" @click="tambahManual">Tambah</UiButton>
      </div>
      <p v-if="galatBaru" class="text-sm text-red-700" role="alert" data-testid="disiplin-ket-galat-baru">{{ galatBaru }}</p>
      <p v-else class="text-xs text-slate-500">Label: Pasal … ayat (…) huruf … angka … · tekan Enter untuk menambah.</p>
    </div>
  </div>
</template>
