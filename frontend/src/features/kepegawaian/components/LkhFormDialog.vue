<script setup lang="ts">
/**
 * Form LKH (B-12b, MAKE-013) — salinan isian legacy `views/hr/employee/rwy/lkh/form.php`: tanggal laporan dalam
 * [tanggal minimal, hari ini] dan baris kegiatan berulang (kegiatan, output, jumlah diselesaikan, jam mulai, jam
 * selesai). Atasan langsung ditentukan server (ditampilkan hanya-baca); Super Admin boleh menimpanya dengan NIP pegawai
 * aktif (`nip_atasan`, keputusan user 13-10-2026). Galat 422 per kolom/baris (`kegiatan.<i>`).
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { Plus, Trash2, X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, reactive, ref, watch } from 'vue'

import { Role } from '@/features/auth/types'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiNotice, UiTextarea, UiTextField } from '@/shared/ui'

import { describeApiError } from '../services/apiErrors'
import { lkhService } from '../services/lkh.service'
import type { LkhItem, LkhKegiatan, LkhOpsi } from '../types'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = defineProps<{ open: boolean; opsi: LkhOpsi | null; row: LkhItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: LkhItem] }>()

/** Baris kegiatan + kunci lokal untuk `:key` (tidak dikirim ke server). */
type BarisKegiatan = LkhKegiatan & { _kunci: number }

let kunci = 0
const kosong = (): BarisKegiatan => ({ _kunci: ++kunci, kegiatan: '', output: '', jumlah_diselesaikan: '', jam_mulai: '', jam_selesai: '' })

const auth = useAuthStore()
const bolehTimpaAtasan = computed(() => auth.role === Role.SUPER_ADMIN)

const isian = reactive<{ tgl_laporan: string; nip_atasan: string; kegiatan: BarisKegiatan[] }>({ tgl_laporan: '', nip_atasan: '', kegiatan: [kosong()] })
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => ({
    tgl_laporan: isian.tgl_laporan,
    nip_atasan: isian.nip_atasan,
    kegiatan: isian.kegiatan.length,
    ...Object.fromEntries(isian.kegiatan.map(({ kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai }, i) => [`kegiatan.${i}`, JSON.stringify([kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai])])),
  }),
})

/** Pesan kotak merah dari galat 422 yang bukan milik satu isian (mis. `kegiatan` = "minimal satu kegiatan"). */
const gabungUmum = (galat: Record<string, string>): string =>
  Object.entries(galat)
    .filter(([k]) => k !== 'tgl_laporan' && k !== 'nip_atasan' && !k.startsWith('kegiatan.'))
    .map(([, v]) => v)
    .join(' ')

// CR-394: galat daftar kegiatan (`kegiatan`, "minimal satu kegiatan") hilang begitu isi salah satu baris diubah — di bawah
// daftar maupun di kotak merah — tanpa menekan Simpan lagi. `useGalatForm` hanya menghapusnya saat JUMLAH baris berubah.
watch(
  () => JSON.stringify(isian.kegiatan.map(({ kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai }) => [kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai])),
  () => {
    if (!('kegiatan' in errors.value)) return
    const kotakDariGalat = umum.value === gabungUmum(errors.value)
    delete errors.value.kegiatan
    if (kotakDariGalat) umum.value = gabungUmum(errors.value)
  },
  { flush: 'sync' },
)

watch(
  () => props.open,
  async (open) => {
    if (!open) return
    errors.value = {}
    umum.value = ''
    isian.tgl_laporan = props.row?.tgl_laporan ?? props.opsi?.tanggal_maksimal ?? ''
    isian.nip_atasan = ''
    isian.kegiatan = [kosong()]
    if (props.row) {
      try {
        const detail = await lkhService.detail(props.row.id)
        isian.kegiatan = detail.kegiatan?.length ? detail.kegiatan.map((k) => ({ ...k, _kunci: ++kunci })) : [kosong()]
      } catch (e) {
        umum.value = describeApiError(e).message
      }
    }
  },
  { immediate: true },
)

const tambahBaris = (): void => void isian.kegiatan.push(kosong())
const hapusBaris = (i: number): void => {
  isian.kegiatan.splice(i, 1)
  if (isian.kegiatan.length === 0) isian.kegiatan.push(kosong())
}

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  try {
    const data = {
      tgl_laporan: isian.tgl_laporan,
      kegiatan: isian.kegiatan.map((k) => ({ kegiatan: k.kegiatan, output: k.output, jumlah_diselesaikan: k.jumlah_diselesaikan, jam_mulai: k.jam_mulai, jam_selesai: k.jam_selesai })),
      ...(bolehTimpaAtasan.value && isian.nip_atasan.trim() ? { nip_atasan: isian.nip_atasan.trim() } : {}),
      // Tambah untuk pegawai sasaran opsi (tab LKH Detail Pegawai, role 1/3); ubah memakai pemilik baris.
      ...(!props.row && props.opsi?.nip ? { nip: props.opsi.nip } : {}),
    }
    const row = props.row ? await lkhService.update(props.row.id, data) : await lkhService.create(data)
    emit('saved', row)
    emit('update:open', false)
  } catch (e) {
    if (isApiError(e) && e.status === 422 && e.errors) {
      errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v?.[0] ?? '']))
      umum.value = gabungUmum(errors.value)
    } else {
      umum.value = describeApiError(e).message
    }
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const KOLOM: { key: keyof LkhKegiatan; label: string; type?: 'time' }[] = [
  { key: 'kegiatan', label: 'Kegiatan' },
  { key: 'output', label: 'Output' },
  { key: 'jumlah_diselesaikan', label: 'Jumlah diselesaikan' },
  { key: 'jam_mulai', label: 'Jam mulai', type: 'time' },
  { key: 'jam_selesai', label: 'Jam selesai', type: 'time' },
]
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="busy" :open="open" @update:open="(v) => (v ? emit('update:open', true) : tutup())">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/50" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] max-w-4xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl bg-white p-6 shadow-panel focus:outline-none"
        data-testid="lkh-dialog"
      >
        <div class="mb-5 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-h5 text-slate-900">{{ row ? 'Ubah' : 'Tambah' }} Laporan Kerja Harian</DialogTitle>
            <DialogDescription class="text-body2 text-slate-500">
              <template v-if="opsi">Tanggal laporan {{ tgl(opsi.tanggal_minimal) }} s.d. {{ tgl(opsi.tanggal_maksimal) }}.</template>
              <template v-if="opsi?.atasan"> Diverifikasi oleh atasan langsung: {{ opsi.atasan.nama.replace(/\.$/, '') }}.</template>
            </DialogDescription>
          </div>
          <DialogClose :disabled="busy" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <UiNotice v-if="opsi && !opsi.atasan" tone="warning" class="mb-4" data-testid="lkh-tanpa-atasan">
          Atasan langsung belum ditemukan; periksa riwayat jabatan Anda sebelum mengirim LKH.
        </UiNotice>

        <form class="space-y-4" data-testid="lkh-form" @submit.prevent="simpan">
          <UiTextField
            v-model="isian.tgl_laporan"
            class="max-w-xs"
            type="date"
            label="Tanggal Laporan"
            required
            :state="errors.tgl_laporan ? 'error' : 'default'"
            :help-text="errors.tgl_laporan"
            data-testid="lkh-tanggal"
          />
          <UiTextField
            v-if="bolehTimpaAtasan"
            v-model="isian.nip_atasan"
            class="max-w-md"
            label="NIP Atasan (opsional)"
            inputmode="numeric"
            :state="errors.nip_atasan ? 'error' : 'default'"
            :help-text="errors.nip_atasan || 'Kosongkan untuk memakai atasan langsung otomatis. Harus NIP pegawai aktif.'"
            data-testid="lkh-nip-atasan"
          />

          <fieldset class="space-y-3">
            <legend class="mb-2 text-body2 font-semibold text-slate-800">Kegiatan *</legend>
            <div
              v-for="(baris, i) in isian.kegiatan"
              :key="baris._kunci"
              class="grid grid-cols-1 gap-2 rounded-xl border border-slate-200 p-3 md:grid-cols-2 lg:grid-cols-[2fr_2fr_1.1fr_1.2fr_1.2fr_auto]"
              :data-testid="`lkh-baris-${i}`"
            >
              <template v-for="k in KOLOM" :key="k.key">
                <UiTextarea v-if="k.key === 'kegiatan' || k.key === 'output'" v-model="baris[k.key]" :label="k.label" :rows="2" :data-field="k.key" />
                <UiTextField v-else v-model="baris[k.key]" :type="k.type ?? 'text'" :label="k.label" :data-field="k.key" />
              </template>
              <button
                type="button"
                class="self-end rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-danger"
                :aria-label="`Hapus baris kegiatan ${i + 1}`"
                @click="hapusBaris(i)"
              >
                <Trash2 class="h-4 w-4" aria-hidden="true" />
              </button>
              <p v-if="errors[`kegiatan.${i}`]" role="alert" class="text-caption text-danger col-span-full">{{ errors[`kegiatan.${i}`] }}</p>
            </div>
            <p v-if="errors.kegiatan" role="alert" class="text-caption text-danger">{{ errors.kegiatan }}</p>
            <UiButton type="button" variant="secondary" data-testid="lkh-tambah-baris" @click="tambahBaris">
              <Plus class="h-4 w-4" aria-hidden="true" /> Tambah kegiatan
            </UiButton>
          </fieldset>

          <UiNotice v-if="umum" tone="danger" data-testid="lkh-error">{{ umum }}</UiNotice>

          <div class="flex justify-end gap-2">
            <UiButton type="button" variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
            <UiButton type="submit" :loading="busy" data-testid="lkh-simpan">Simpan</UiButton>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
