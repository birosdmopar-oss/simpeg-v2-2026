<script lang="ts">
/**
 * CR-348 (Kelola Data V2, Figma `2991:169356` petak terbuka, `2991:170028` dipilih): panel "Riwayat Kepegawaian" yang
 * bisa dibuka-tutup, menggantikan baris tab riwayat lama (RiwayatMenuTabs, dihapus CR-350) di Detail Pegawai. Isinya petak
 * jenis riwayat (urutan descriptor backend + "Riwayat Perubahan" bila boleh); bagian jenis terpilih dirender halaman di
 * bawah panel (`role="tabpanel"` dengan id {@link ID_ISI_RIWAYAT}).
 *
 * CR-350 (Figma `2908:181335` popover, `2909:182431` kepala "Dipilih: …"):
 * - tombol "Cari riwayat" di kepala panel membuka popover berisi kotak "Cari riwayat…" + daftar jenis (`listbox`), dengan
 *   lencana "Bisa tambah" untuk jenis yang boleh ditambah (`can_create` descriptor). Panah atas/bawah memindah pilihan
 *   aktif (`aria-activedescendant`), Enter memilih, Esc menutup;
 * - subjudul kepala = "Dipilih: <jenis>" bila ada pilihan, selain itu "N jenis riwayat".
 *
 * Aksesibel: tombol kepala `aria-expanded`/`aria-controls`; petak = `tablist`/`tab` (`aria-selected`), fokus berpindah
 * dengan panah/Home/End (roving tabindex), Enter/Spasi memilih (tombol asli).
 */
import { ChevronDown, History, Search } from 'lucide-vue-next'
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'radix-vue'
import { computed, nextTick, ref, watch } from 'vue'

import { UiSearchInput } from '@/shared/ui'

import type { RiwayatMenu } from '../types'

/** Id wadah bagian jenis terpilih (tabpanel) di halaman. */
export const ID_ISI_RIWAYAT = 'riwayat-terpilih'
/** Id petak satu jenis (dipakai `aria-labelledby` tabpanel). */
export const idPetakRiwayat = (key: string): string => `riwayat-tab-${key}`
</script>

<script setup lang="ts">
const props = defineProps<{ menus: RiwayatMenu[]; modelValue: string; open: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [key: string]; 'update:open': [value: boolean] }>()

const idDaftar = 'riwayat-panel-daftar'
const idOpsi = (key: string): string => `riwayat-opsi-${key}`
const daftar = ref<HTMLElement | null>(null)

/** Petak yang menerima Tab (roving): jenis terpilih, atau petak pertama. */
const kunciFokus = computed(() => (props.menus.some((m) => m.key === props.modelValue) ? props.modelValue : (props.menus[0]?.key ?? '')))
const terpilih = computed(() => props.menus.find((m) => m.key === props.modelValue) ?? null)

function pilih(key: string): void {
  emit('update:modelValue', key)
}

async function fokusIndeks(i: number): Promise<void> {
  await nextTick()
  daftar.value?.querySelectorAll<HTMLElement>('[role="tab"]')[i]?.focus()
}

function onKey(e: KeyboardEvent, i: number): void {
  const n = props.menus.length
  if (n === 0) return
  const ke = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1, Home: 0, End: n - 1 }[e.key]
  if (ke === undefined) return
  e.preventDefault()
  void fokusIndeks((ke + n) % n)
}

/* ---- CR-350: popover "Cari riwayat…" ---- */
const cariBuka = ref(false)
const cari = ref('')
const aktif = ref(0)
const hasil = computed(() => {
  const q = cari.value.trim().toLowerCase()
  return q ? props.menus.filter((m) => m.label.toLowerCase().includes(q)) : props.menus
})
watch(hasil, () => {
  aktif.value = 0
})
watch(cariBuka, (buka) => {
  if (!buka) return
  cari.value = ''
  const i = props.menus.findIndex((m) => m.key === props.modelValue)
  aktif.value = i < 0 ? 0 : i
})

function pilihDariCari(key: string): void {
  pilih(key)
  cariBuka.value = false
}

function onKeyCari(e: KeyboardEvent): void {
  const n = hasil.value.length
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
    e.preventDefault()
    if (n > 0) aktif.value = (aktif.value + (e.key === 'ArrowDown' ? 1 : -1) + n) % n
  } else if (e.key === 'Enter') {
    const m = hasil.value[aktif.value]
    if (m) {
      e.preventDefault()
      pilihDariCari(m.key)
    }
  }
}
</script>

<template>
  <section class="rounded-v5-lg border border-v5-border-subtle bg-white" data-testid="riwayat-panel" :data-open="open || undefined">
    <div class="flex items-center gap-2 pr-3">
      <h2 class="min-w-0 flex-1">
        <button
          type="button"
          class="flex w-full items-center gap-3 rounded-v5-lg px-5 py-4 text-left transition hover:bg-slate-50/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
          :aria-expanded="open"
          :aria-controls="idDaftar"
          data-testid="riwayat-panel-toggle"
          @click="emit('update:open', !open)"
        >
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-v5-md bg-slate-100 text-v5-text-secondary" aria-hidden="true">
            <History class="h-4 w-4" />
          </span>
          <span class="min-w-0 flex-1">
            <span class="block text-[1rem] font-semibold leading-6 text-v5-text">Riwayat Kepegawaian</span>
            <span class="block truncate text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="riwayat-panel-jumlah">
              {{ terpilih ? `Dipilih: ${terpilih.label}` : `${menus.length} jenis riwayat` }}
            </span>
          </span>
          <ChevronDown class="h-5 w-5 shrink-0 text-v5-text-muted transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true" />
        </button>
      </h2>

      <PopoverRoot v-model:open="cariBuka">
        <PopoverTrigger
          class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2 data-[state=open]:bg-slate-100"
          aria-label="Cari riwayat"
          data-testid="riwayat-cari-buka"
        >
          <Search class="h-4 w-4" aria-hidden="true" />
        </PopoverTrigger>
        <PopoverPortal>
          <PopoverContent
            align="end"
            :side-offset="8"
            class="z-50 w-[19rem] rounded-v5-lg border border-v5-border-subtle bg-white p-2 shadow-v5-glass-thick"
            aria-label="Cari riwayat"
            data-testid="riwayat-cari-popover"
            @keydown="onKeyCari"
          >
            <UiSearchInput
              v-model="cari"
              placeholder="Cari riwayat..."
              label="Cari riwayat"
              role="combobox"
              aria-expanded="true"
              aria-controls="riwayat-cari-daftar"
              :aria-activedescendant="hasil[aktif] ? idOpsi(hasil[aktif].key) : undefined"
              data-testid="riwayat-cari-input"
            />
            <ul id="riwayat-cari-daftar" class="scrollbar-slim mt-2 max-h-80 space-y-1 overflow-y-auto" role="listbox" aria-label="Daftar riwayat">
              <li
                v-for="(menu, i) in hasil"
                :id="idOpsi(menu.key)"
                :key="menu.key"
                role="option"
                :aria-selected="menu.key === modelValue"
                class="flex cursor-pointer items-center gap-2 rounded-v5-md border px-3 py-2 text-[0.8125rem] leading-5 transition"
                :class="[
                  menu.key === modelValue ? 'border-brand-tertiary bg-brand-secondary font-semibold text-brand-primary' : 'border-v5-border-subtle text-v5-text hover:bg-slate-50',
                  i === aktif ? 'ring-2 ring-brand-tertiary/40' : '',
                ]"
                :data-opsi="menu.key"
                @click="pilihDariCari(menu.key)"
                @mousemove="aktif = i"
              >
                <span class="min-w-0 flex-1 truncate">{{ menu.label }}</span>
                <span
                  v-if="menu.bisaTambah"
                  class="shrink-0 rounded-full bg-success-soft px-2 py-0.5 text-[0.6875rem] font-medium text-success-strong"
                  data-testid="riwayat-bisa-tambah"
                >Bisa tambah</span>
              </li>
              <li v-if="hasil.length === 0" class="px-3 py-3 text-[0.8125rem] text-v5-text-muted">Menu tidak ditemukan.</li>
            </ul>
          </PopoverContent>
        </PopoverPortal>
      </PopoverRoot>
    </div>

    <div v-show="open" :id="idDaftar" class="px-5 pb-5" data-testid="riwayat-panel-isi">
      <div
        ref="daftar"
        role="tablist"
        aria-label="Menu riwayat pegawai"
        class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3"
        data-testid="riwayat-tabs"
      >
        <button
          v-for="(menu, i) in menus"
          :id="idPetakRiwayat(menu.key)"
          :key="menu.key"
          type="button"
          role="tab"
          :aria-selected="menu.key === modelValue"
          :aria-controls="menu.key === modelValue ? ID_ISI_RIWAYAT : undefined"
          :tabindex="menu.key === kunciFokus ? 0 : -1"
          class="flex min-h-10 items-center rounded-v5-md border px-3 py-2 text-left text-[0.8125rem] leading-5 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
          :class="
            menu.key === modelValue
              ? 'border-brand-tertiary bg-brand-secondary font-semibold text-brand-primary'
              : 'border-v5-border-subtle bg-white text-v5-text hover:border-v5-border hover:bg-slate-50'
          "
          :data-menu="menu.key"
          @click="pilih(menu.key)"
          @keydown="onKey($event, i)"
        >
          {{ menu.label }}
        </button>
      </div>
    </div>
  </section>
</template>
