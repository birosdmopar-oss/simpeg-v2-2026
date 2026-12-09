<script setup lang="ts">
/**
 * Proses pengajuan perubahan Data Umum (B-04, MAKE-011): ApprovalDialog (alasan wajib saat Tolak) dengan slot `diff`
 * berisi perbandingan "Sekarang" ↔ "Diajukan" dari `GET biodata/pengajuan/{id}` → `perubahan`, plus foto pengajuan
 * (`GET …/foto` → object URL, dicabut saat dialog ditutup/dilepas). `can_process` false → pemberitahuan dan tombol
 * proses nonaktif. Kirim `POST biodata/pengajuan/{id}/process`. Galat 403/404/422 ditampilkan; sukses → `processed`.
 * Dibuka dari Detail Pegawai dan tabel antrean Notifikasi → Butuh Approval (CR-240; halaman `AntreanBiodataPage` MAKE-014 dihapus); pemilik melihat perubahannya di Data
 * Umum lewat `PerubahanBiodataTabel`.
 * CR-232: pemberitahuan "tidak dapat diproses" = `UiNotice appearance="v5"` berjudul (Figma `2446:38197`); teks isi tetap main.
 *
 * CR-228: proses mengirim `versi` (dari detail) sebagai pengaman; 409 (`pengajuan_sudah_diproses`/`pengajuan_berubah`) dan
 * 404 (pengajuan ditarik) → toast berpesan server, dialog ditutup, dan `stale` dipancarkan supaya induk memuat ulang
 * daftar/detail.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import type { ApprovalAksi, ApprovalPayload } from '@/shared/components/approvalActions'
import { UiNotice, UiContentSkeleton, useToast } from '@/shared/ui'

import { galatKonflikProses } from '../kunciPengajuan'
import { describeApiError } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import type { PengajuanBiodataDetail, PerubahanBiodata } from '../types'

import PerubahanBiodataTabel from './PerubahanBiodataTabel.vue'

/** `idHist` dinormalkan service; tetap diterima sebagai string/angka (MySQLi mengirim INT sebagai string, CR-049). */
const props = defineProps<{ open: boolean; mode: ApprovalAksi; idHist: number | string; nama: string; modeBisaGanti?: boolean }>()
const idHist = computed(() => Number(props.idHist))
const emit = defineEmits<{ 'update:open': [value: boolean]; 'update:mode': [value: ApprovalAksi]; processed: [detail: PengajuanBiodataDetail]; stale: [] }>()
const toast = useToast()

const detail = ref<PengajuanBiodataDetail | null>(null)
const memuat = ref(false)
const busy = ref(false)
const error = ref('')
const fotoUrl = ref<string | null>(null)
let token = 0

function lepasFoto(): void {
  if (fotoUrl.value) URL.revokeObjectURL(fotoUrl.value)
  fotoUrl.value = null
}

watch(
  () => [props.open, props.idHist] as const,
  async ([open]) => {
    const saya = ++token
    lepasFoto()
    // CR-240 R1: detail pengajuan lain tidak boleh terbawa (versi/diff) saat dialog dipakai ulang antar-baris.
    detail.value = null
    if (!open) return
    error.value = ''
    memuat.value = true
    try {
      const hasil = await pegawaiService.pengajuan(idHist.value)
      if (saya !== token) return
      detail.value = hasil
      if (hasil.pengajuan.ada_foto) {
        try {
          const blob = await pegawaiService.fotoPengajuan(idHist.value)
          if (saya === token) fotoUrl.value = URL.createObjectURL(blob)
        } catch {
          // Foto tidak tersedia → tanpa pratinjau.
        }
      }
    } catch (e) {
      if (saya !== token) return
      detail.value = null
      // 404 saat membuka = pengajuan sudah ditarik: toast + tutup + induk memuat ulang (sama dengan 404 saat proses).
      const konflik = galatKonflikProses(e)
      if (konflik?.jenis === 'hilang') {
        toast.error(konflik.pesan)
        emit('update:open', false)
        emit('stale')
        return
      }
      error.value = describeApiError(e).message
    } finally {
      if (saya === token) memuat.value = false
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  token++
  lepasFoto()
})

const bolehProses = computed(() => detail.value?.can_process ?? false)

const perubahan = computed<PerubahanBiodata[]>(() => detail.value?.perubahan ?? [])

async function onConfirm(payload: ApprovalPayload): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    const hasil = await pegawaiService.prosesPengajuan(idHist.value, { ...payload, versi: detail.value?.pengajuan.versi ?? null })
    emit('processed', hasil)
    emit('update:open', false)
  } catch (e) {
    const konflik = galatKonflikProses(e)
    if (konflik) {
      toast.error(konflik.pesan)
      emit('update:open', false)
      emit('stale')
      return
    }
    const pesan = isApiError(e) ? Object.values(e.errors ?? {})[0]?.[0] : undefined
    error.value = pesan ?? describeApiError(e).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <ApprovalDialog
    :open="open"
    :mode="mode"
    :subject="`pengajuan Data Umum — ${nama}`"
    description="Periksa perubahan yang diajukan sebelum memproses."
    :loading="busy"
    :error="error"
    :disabled="memuat || !bolehProses"
    :mode-bisa-ganti="modeBisaGanti"
    @update:open="(v) => emit('update:open', v)"
    @update:mode="(v) => emit('update:mode', v)"
    @confirm="onConfirm"
  >
    <template #diff>
      <div data-testid="pengajuan-diff">
        <UiNotice v-if="detail && !bolehProses" appearance="v5" tone="warning" title="Pengajuan tidak dapat diproses" class="mb-3" data-testid="pengajuan-tidak-bisa-diproses">
          Pengajuan ini sudah diproses atau di luar lingkup Anda; tidak dapat disetujui/ditolak.
        </UiNotice>
        <img v-if="fotoUrl" :src="fotoUrl" alt="Foto yang diajukan" class="mb-3 h-28 w-24 rounded-lg object-cover" data-testid="pengajuan-foto" />
        <UiContentSkeleton v-if="memuat" varian="detail" label="Memuat perubahan" />
        <PerubahanBiodataTabel v-else-if="detail" :perubahan="perubahan" />
      </div>
    </template>
  </ApprovalDialog>
</template>
