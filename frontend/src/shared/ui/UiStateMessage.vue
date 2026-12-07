<script setup lang="ts">
/**
 * State Message V5 (CR-195, spesifikasi §3.3/§4.5): pengganti isi daftar saat tidak ada data, pencarian tidak
 * ditemukan, tanpa akses, galat memuat, atau luring. Isi: ikon dalam lingkaran, judul, deskripsi, dan slot `actions`
 * opsional (tombol "Coba lagi" / "Reset Filter" / "Tambah …" dikirim halaman, K8). Komponen ini tidak memanggil API.
 *
 * Judul/deskripsi bawaan per tipe hanya cadangan; halaman boleh mengirim teks sendiri lewat prop. Galat dan luring
 * memakai `role="alert"` (muncul setelah aksi memuat gagal); tipe lain `role="status"`.
 */
import { CircleAlert, Inbox, Lock, SearchX, WifiOff } from 'lucide-vue-next'
import { computed } from 'vue'

export type StateMessageType = 'no-data' | 'no-result' | 'no-permission' | 'error' | 'offline'

const props = withDefaults(
  defineProps<{
    type?: StateMessageType
    title?: string
    description?: string
    compact?: boolean
    /** CR-196 (aditif): elemen judul, mis. `h1` bila State Message adalah isi utama halaman (403). */
    titleTag?: 'p' | 'h1' | 'h2' | 'h3'
    /**
     * CR-196 (aditif): kode di atas judul, mis. "403" pada halaman Akses ditolak. R2 (keputusan Horii): tampil besar
     * seperti main — `text-5xl font-bold text-brand-primary` (token biru V5 yang menggantikan biru main).
     */
    code?: string
  }>(),
  { type: 'no-data', title: '', description: '', compact: false, titleTag: 'p', code: '' },
)

const TIPE = {
  'no-data': { icon: Inbox, title: 'Belum ada data', tone: 'bg-brand-secondary text-brand-primary' },
  'no-result': { icon: SearchX, title: 'Data tidak ditemukan', tone: 'bg-brand-secondary text-brand-primary' },
  'no-permission': { icon: Lock, title: 'Anda tidak memiliki akses', tone: 'bg-warning-soft text-warning-strong' },
  error: { icon: CircleAlert, title: 'Data gagal dimuat', tone: 'bg-danger-soft text-danger-strong' },
  offline: { icon: WifiOff, title: 'Tidak ada koneksi', tone: 'bg-slate-100 text-v5-text-secondary' },
} as const

const info = computed(() => TIPE[props.type])
const judul = computed(() => props.title || info.value.title)
const peran = computed(() => (props.type === 'error' || props.type === 'offline' ? 'alert' : 'status'))
</script>

<template>
  <div
    :role="peran"
    class="flex flex-col items-center text-center"
    :class="compact ? 'gap-2 px-4 py-6' : 'gap-3 px-6 py-12'"
    :data-state="type"
    data-ui="state-message"
  >
    <span class="grid place-items-center rounded-full" :class="[info.tone, compact ? 'h-10 w-10' : 'h-14 w-14']" aria-hidden="true">
      <component :is="info.icon" :class="compact ? 'h-5 w-5' : 'h-6 w-6'" />
    </span>
    <p v-if="code" class="text-5xl font-bold text-brand-primary" data-ui="state-code">{{ code }}</p>
    <component :is="titleTag" class="text-[0.9375rem] font-semibold leading-6 text-v5-text">{{ judul }}</component>
    <p v-if="description || $slots.description" class="max-w-md text-[0.8125rem] leading-5 text-v5-text-muted">
      <slot name="description">{{ description }}</slot>
    </p>
    <div v-if="$slots.actions" class="mt-1 flex flex-wrap items-center justify-center gap-2">
      <slot name="actions" />
    </div>
  </div>
</template>
