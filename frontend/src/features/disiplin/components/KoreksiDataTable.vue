<script setup lang="ts">
/**
 * Permohonan koreksi data dari pegawai — PIC (PRD §6.2 Tugas Saya, prototipe v31 `vTugas()` bagian koreksi data; MAKE-516
 * `GET koreksi-data`). Antrean → dua aksi cepat tombol ikon (AGENTS.md §1): "Unduh bukti" dan "Proses". Proses membuka dialog
 * ringkasan + hasil Selesai/Tolak + tanggapan wajib (≤ 2000); penolakan beralasan dikirim ke pemohon lewat N12 dan diaudit
 * (keputusan 10 Sahisnu, deviasi dari v31 yang hanya "Tandai selesai"); penolakan lewat ConfirmDialog. 409
 * `koreksi_data_sudah_diproses` → daftar dimuat ulang.
 */
import { ClipboardCheck, Download } from 'lucide-vue-next'
import { computed, ref } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { useStickyActionsShadow } from '@/shared/composables/useStickyActionsShadow'
import { UiButton, UiFormDialog, UiIconButton, UiNotice, UiRadioGroup, UiTableSkeleton, UiTextarea, useToast } from '@/shared/ui'

import { MAKS_TANGGAPAN_KOREKSI } from '../constants'
import { formatTanggal, formatWaktu } from '../kasus'
import { disiplinService, galatKolom, kodeGalat, pesanGalat } from '../services/disiplin.service'
import type { KoreksiData } from '../types'

const props = withDefaults(defineProps<{ items: KoreksiData[]; memuat?: boolean }>(), { memuat: false })
const emit = defineEmits<{ diproses: [] }>()

const toast = useToast()
const wadah = ref<HTMLElement | null>(null)
const { actionsShadow, updateActionsShadow } = useStickyActionsShadow(wadah, [() => props.items, () => props.memuat])
const TH = 'px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'

// Unduh bukti
const mengunduh = ref<number | null>(null)
async function unduhBukti(item: KoreksiData): Promise<void> {
  if (mengunduh.value !== null) return
  mengunduh.value = item.id
  try {
    simpanBerkas(await disiplinService.unduhBukti(item))
  } catch (err) {
    toast.error(pesanGalat(err, 'Bukti gagal diunduh.'))
  } finally {
    mengunduh.value = null
  }
}

// Proses
const OPSI_HASIL = [
  { value: 'selesai', label: 'Selesai — data diperbaiki' },
  { value: 'ditolak', label: 'Tolak permohonan' },
]
const dipilih = ref<KoreksiData | null>(null)
const dialog = ref(false)
const hasil = ref<'selesai' | 'ditolak'>('selesai')
const tanggapan = ref('')
const galat = ref<Record<string, string>>({})
const mengirim = ref(false)
const konfirmasiTolak = ref(false)
const labelTanggapan = computed(() => (hasil.value === 'ditolak' ? 'Alasan penolakan' : 'Tanggapan / tindakan'))

function proses(item: KoreksiData): void {
  dipilih.value = item
  hasil.value = 'selesai'
  tanggapan.value = 'Data diperbaiki sesuai keputusan'
  galat.value = {}
  dialog.value = true
}

function ajukan(): void {
  if (tanggapan.value.trim() === '') {
    galat.value = { tanggapan: hasil.value === 'ditolak' ? 'Alasan penolakan wajib diisi.' : 'Tanggapan wajib diisi.' }
    return
  }
  galat.value = {}
  if (hasil.value === 'ditolak') konfirmasiTolak.value = true
  else void kirim()
}

async function kirim(): Promise<void> {
  const item = dipilih.value
  if (!item) return
  mengirim.value = true
  try {
    const r = await disiplinService.selesaiKoreksiData(item.id, hasil.value, tanggapan.value)
    toast.success(r.status === 'ditolak' ? `Permohonan ${r.nomor} ditolak; alasan dikirim ke pemohon.` : `Permohonan ${r.nomor} ditandai selesai.`)
    dialog.value = false
    konfirmasiTolak.value = false
    emit('diproses')
  } catch (err) {
    konfirmasiTolak.value = false
    galat.value = galatKolom(err)
    toast.error(pesanGalat(err, 'Permohonan gagal diproses.'))
    if (kodeGalat(err) === 'koreksi_data_sudah_diproses') {
      dialog.value = false
      emit('diproses')
    }
  } finally {
    mengirim.value = false
  }
}

function tenggat(item: KoreksiData): string {
  if (!item.batas) return '—'
  if (item.lewat_hari && item.lewat_hari > 0) return `${formatTanggal(item.batas)} · Lewat ${item.lewat_hari} HK`
  return item.sisa_hari_kerja !== null && item.sisa_hari_kerja !== undefined ? `${formatTanggal(item.batas)} · sisa ${item.sisa_hari_kerja} HK` : formatTanggal(item.batas)
}
</script>

<template>
  <div ref="wadah" class="table-fill scrollbar-slim overflow-x-auto" data-testid="disiplin-koreksi-tabel" @scroll.passive="updateActionsShadow">
    <table class="min-w-full text-sm">
      <thead class="bg-slate-50">
        <tr>
          <th scope="col" :class="TH">Nomor</th>
          <th scope="col" :class="TH">Pemohon</th>
          <th scope="col" :class="TH">Kasus</th>
          <th scope="col" :class="TH">Data</th>
          <th scope="col" :class="TH">Diajukan</th>
          <th scope="col" :class="TH">Tenggat</th>
          <th scope="col" :class="[TH, 'sticky right-0 z-10 bg-slate-50 text-right', { 'shadow-sticky-end': actionsShadow }]">Aksi</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-if="memuat">
          <td colspan="7" class="p-0"><UiTableSkeleton :rows="3" :cols="7" label="Memuat permohonan koreksi data" /></td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td colspan="7" class="p-0" data-testid="disiplin-koreksi-tabel-kosong"><div class="isi-kosong px-4 py-8 text-center text-slate-500">Tidak ada permohonan koreksi data yang menunggu.</div></td>
        </tr>
        <template v-else>
          <tr v-for="r in items" :key="r.id" class="group" :data-testid="`disiplin-koreksi-baris-${r.id}`">
            <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ r.nomor }}</td>
            <td class="px-4 py-3">
              <p class="text-slate-800">{{ r.pemohon?.nama ?? '—' }}</p>
              <p class="text-xs text-slate-500">{{ r.pemohon?.nip ?? '' }}</p>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ r.kasus?.nomor ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-700">{{ r.data_label }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ formatWaktu(r.diajukan_pada) }}</td>
            <td class="whitespace-nowrap px-4 py-3" :class="r.lewat_hari && r.lewat_hari > 0 ? 'font-medium text-red-700' : 'text-slate-600'">{{ tenggat(r) }}</td>
            <td class="sticky right-0 z-10 bg-white px-4 py-3 text-right group-hover:bg-slate-50" :class="{ 'shadow-sticky-end': actionsShadow }">
              <div class="flex justify-end gap-1">
                <UiIconButton
                  :icon="Download"
                  :label="`Unduh bukti ${r.nomor}`"
                  :disabled="!r.bukti || mengunduh !== null"
                  :disabled-reason="!r.bukti ? 'Tidak ada bukti' : 'Sedang mengunduh'"
                  :testid="`disiplin-koreksi-bukti-${r.id}`"
                  @click="unduhBukti(r)"
                />
                <UiIconButton
                  :icon="ClipboardCheck"
                  :label="`Proses ${r.nomor}`"
                  :disabled="r.status !== 'diajukan'"
                  disabled-reason="Permohonan sudah diproses"
                  :testid="`disiplin-koreksi-proses-${r.id}`"
                  @click="proses(r)"
                />
              </div>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>

  <UiFormDialog v-model:open="dialog" :title="`Proses ${dipilih?.nomor ?? ''}`" :description="dipilih?.data_label" size="md" testid="disiplin-koreksi-proses-dialog">
    <form v-if="dipilih" id="disiplin-koreksi-proses-form" class="flex flex-col gap-4" novalidate @submit.prevent="ajukan">
      <dl class="grid gap-3 rounded-lg bg-slate-50 px-4 py-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-slate-500">Kasus</dt>
          <dd class="text-slate-900">{{ dipilih.kasus?.nomor ?? '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Pemohon</dt>
          <dd class="text-slate-900">{{ dipilih.pemohon?.nama ?? '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Tercatat</dt>
          <dd class="text-slate-900">{{ dipilih.tercatat }}</dd>
        </div>
        <div>
          <dt class="text-xs text-slate-500">Seharusnya</dt>
          <dd class="text-slate-900">{{ dipilih.seharusnya }}</dd>
        </div>
        <div v-if="dipilih.penjelasan" class="sm:col-span-2">
          <dt class="text-xs text-slate-500">Penjelasan</dt>
          <dd class="whitespace-pre-line text-slate-900">{{ dipilih.penjelasan }}</dd>
        </div>
      </dl>
      <UiNotice tone="info">Perbaikan data riwayat atau potongan dilakukan di modul pemiliknya; catat tindakannya di tanggapan.</UiNotice>
      <UiRadioGroup v-model="hasil" :options="OPSI_HASIL" label="Hasil" direction="column" required data-testid="disiplin-koreksi-proses-hasil" />
      <UiTextarea
        v-model="tanggapan"
        :label="labelTanggapan"
        :hint="hasil === 'ditolak' ? 'Alasan dikirim ke pemohon dan tercatat di jejak audit.' : ''"
        :max-chars="MAKS_TANGGAPAN_KOREKSI"
        :rows="3"
        required
        :error="galat.tanggapan"
        testid="disiplin-koreksi-proses-tanggapan"
      />
    </form>
    <template #footer>
      <UiButton variant="secondary" appearance="outline" :disabled="mengirim" @click="dialog = false">Batal</UiButton>
      <UiButton
        type="submit"
        form="disiplin-koreksi-proses-form"
        :variant="hasil === 'ditolak' ? 'error' : 'primary'"
        :loading="mengirim && !konfirmasiTolak"
        data-testid="disiplin-koreksi-proses-kirim"
      >
        {{ hasil === 'ditolak' ? 'Tolak permohonan' : 'Tandai selesai' }}
      </UiButton>
    </template>
  </UiFormDialog>
  <ConfirmDialog
    v-model:open="konfirmasiTolak"
    :title="`Tolak permohonan ${dipilih?.nomor ?? ''}?`"
    description="Permohonan ditolak dan alasan penolakan dikirim ke pemohon. Status tidak dapat diubah lagi."
    confirm-label="Ya, tolak"
    danger
    :loading="mengirim"
    keep-open
    @confirm="kirim"
  />
</template>
