<script setup lang="ts">
/**
 * Baris Berkas V5 (CR-245, Figma Flow 17 `2659:78129`): kartu ber-border berisi ikon sesuai jenis berkas, nama berkas, dan
 * meta = format dari ekstensi saja (putusan D-1: tanpa ukuran/tanggal). Aksi Unduh = tombol ikon (`UiIconButton`,
 * `aria-label` "Unduh <nama>", tooltip "Unduh") yang hanya tampil bila pemanggil mengizinkan (`bisaUnduh`, hak dari
 * `aksi.*` server — D-3). `disabled` + `disabledReason` = aksi berlaku tetapi sedang tidak boleh (tooltip alasan);
 * `mengunduh` = sedang mengunduh (ikon berputar, `aria-busy`, klik diabaikan). Slot `aksi` untuk aksi lain milik pemanggil.
 *
 * Komponen hanya tampilan: unduhan dijalankan pemanggil lewat event `unduh`.
 * CR-245 R1: Enter/Spasi ditangani eksplisit di `keydown` (default dicegah, jadi klik sintetis browser tidak ikut
 * terpicu → tetap satu kali `unduh`).
 */
import { Download, File, FileImage, FileSpreadsheet, FileText, LoaderCircle } from 'lucide-vue-next'
import type { FunctionalComponent } from 'vue'
import { computed, h } from 'vue'

import UiIconButton from './UiIconButton.vue'

const props = withDefaults(
  defineProps<{
    nama: string
    /**
     * CR-248 R1 (aditif): ekstensi berkas dari server (mis. `file_ext` = "pdf"), dipakai untuk meta dan ikon bila diisi;
     * kosong = diturunkan dari `nama` seperti sebelumnya. Untuk baris yang namanya label ("Surat cuti"), bukan nama berkas.
     */
    ekstensi?: string
    bisaUnduh?: boolean
    disabled?: boolean
    disabledReason?: string
    mengunduh?: boolean
    testid?: string
  }>(),
  { ekstensi: '', bisaUnduh: false, disabled: false, disabledReason: '', mengunduh: false, testid: 'ui-baris-berkas' },
)

const emit = defineEmits<{ unduh: [] }>()

const ekstensiBerkas = computed(() => {
  const dariServer = props.ekstensi.trim().replace(/^\./, '').toLowerCase()
  if (/^[a-z0-9]{1,8}$/.test(dariServer)) return dariServer
  const m = /\.([a-z0-9]{1,8})$/i.exec(props.nama.trim())
  return m ? m[1].toLowerCase() : ''
})
const format = computed(() => ekstensiBerkas.value.toUpperCase())

const ikon = computed(() => {
  const e = ekstensiBerkas.value
  if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'].includes(e)) return FileImage
  if (['xls', 'xlsx', 'csv', 'ods'].includes(e)) return FileSpreadsheet
  if (['pdf', 'doc', 'docx', 'odt', 'txt', 'rtf'].includes(e)) return FileText
  return File
})

const IkonMemuat: FunctionalComponent = (_, { attrs }) => h(LoaderCircle, { ...attrs, class: [attrs.class, 'animate-spin'] })

function onUnduh(): void {
  if (props.disabled || props.mengunduh) return
  emit('unduh')
}
</script>

<template>
  <div
    class="flex items-center gap-3 rounded-v5-md border border-v5-border-subtle bg-white px-4 py-3"
    data-ui="baris-berkas"
    :data-testid="testid"
  >
    <component :is="ikon" class="h-6 w-6 shrink-0 text-brand-tertiary" aria-hidden="true" data-ui="baris-berkas-ikon" />
    <div class="min-w-0 flex-1">
      <p class="break-words text-[0.875rem] font-medium leading-5 text-v5-text" :data-testid="`${testid}-nama`">{{ nama }}</p>
      <p v-if="format" class="text-[0.75rem] leading-4 text-v5-text-muted" :data-testid="`${testid}-meta`">{{ format }}</p>
    </div>
    <div v-if="bisaUnduh || $slots.aksi" class="flex shrink-0 items-center gap-1">
      <slot name="aksi" />
      <UiIconButton
        v-if="bisaUnduh"
        :icon="mengunduh ? IkonMemuat : Download"
        :label="`Unduh ${nama}`"
        tooltip="Unduh"
        :disabled="disabled || mengunduh"
        :disabled-reason="mengunduh ? '' : disabledReason"
        :aria-busy="mengunduh || undefined"
        size="md"
        :testid="`${testid}-unduh`"
        @click="onUnduh"
        @keydown.enter.prevent="onUnduh"
        @keydown.space.prevent="onUnduh"
        @keyup.space.prevent
      />
    </div>
  </div>
</template>
