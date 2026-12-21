<script lang="ts">
/**
 * CR-348 (Kelola Data V2, Figma `2908:181335` tertutup, `2991:169356` terbuka, `2991:170028` dipilih): panel "Riwayat
 * Kepegawaian" yang bisa dibuka-tutup, menggantikan baris tab riwayat (RiwayatMenuTabs) di Detail Pegawai. Isinya petak
 * jenis riwayat (urutan descriptor backend + "Riwayat Perubahan" bila boleh); bagian jenis terpilih dirender halaman di
 * bawah panel (`role="tabpanel"` dengan id {@link ID_ISI_RIWAYAT}).
 *
 * Aksesibel: tombol kepala `aria-expanded`/`aria-controls`; petak = `tablist`/`tab` (`aria-selected`), fokus berpindah
 * dengan panah/Home/End (roving tabindex), Enter/Spasi memilih (tombol asli).
 */
import { ChevronDown, History } from 'lucide-vue-next'
import { computed, nextTick, ref } from 'vue'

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
const daftar = ref<HTMLElement | null>(null)

/** Petak yang menerima Tab (roving): jenis terpilih, atau petak pertama. */
const kunciFokus = computed(() => (props.menus.some((m) => m.key === props.modelValue) ? props.modelValue : (props.menus[0]?.key ?? '')))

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
</script>

<template>
  <section class="rounded-v5-lg border border-v5-border-subtle bg-white" data-testid="riwayat-panel" :data-open="open || undefined">
    <h2>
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
          <span class="block text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="riwayat-panel-jumlah">{{ menus.length }} jenis riwayat</span>
        </span>
        <ChevronDown class="h-5 w-5 shrink-0 text-v5-text-muted transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true" />
      </button>
    </h2>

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
