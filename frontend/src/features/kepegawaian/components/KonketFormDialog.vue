<script setup lang="ts">
/**
 * Form Konfirmasi Ketidakhadiran (B-13, MAKE-013) — salinan isian legacy `views/hr/employee/rwy/konket/form.php`
 * (pegawai) dan `form_ad.php` (role 1/3: pilih pegawai, Pengaruh ke Tukin). Tanggal dibatasi [tanggal minimal, hari ini]
 * (aturan server tetap mengikat, 422 per kolom); Dinas Luar (kategori 8) gabungan meminta peserta. Admin memilih
 * pegawai dan peserta lewat pencarian nama atau NIP (CR-389); pegawai biasa mengisi NIP peserta satu per baris karena
 * `GET pegawai` tidak terbuka untuk role-nya. Berkas bukti wajib saat tambah (5 MB, jpg/jpeg/png/gif/pdf/
 * xls/xlsx/doc/docx).
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'
import { X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, reactive, ref, watch } from 'vue'

import PencarianPegawai, { type HasilPegawai } from '@/features/konten/components/PencarianPegawai.vue'
import PegawaiPicker from '@/features/layanan/components/PegawaiPicker.vue'
import { isApiError } from '@/lib/axios'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiNotice, UiRadioGroup, UiSelect, UiTextarea, UiTextField } from '@/shared/ui'

import { describeApiError } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import { konketService, type KonketIsian } from '../services/konket.service'
import type { KonketItem, KonketOpsi } from '../types'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = defineProps<{ open: boolean; opsi: KonketOpsi; row: KonketItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: KonketItem] }>()

const EKSTENSI = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'xls', 'xlsx', 'doc', 'docx']

const isian = reactive({ nip: '', date_start: '', date_end: '', kategori: '', jenis_dinas: '0', affect_tukin: '1', alasan: '', peserta: '' })
const berkas = ref<File | null>(null)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => ({ ...isian, file_bukti: berkas.value }),
  ikut: { date_start: ['date_end'], date_end: ['date_start'], kategori: ['peserta', 'jenis_dinas'] },
})

const admin = computed(() => props.opsi.mode === 'admin')
const dinas = computed(() => Number(isian.kategori) === props.opsi.kategori_dinas)
const gabungan = computed(() => dinas.value && isian.jenis_dinas === '1')
const jenisOpsi = computed(() => props.opsi.jenis.map((j) => ({ value: String(j.kategori), label: j.jenis_konket })))

watch(
  () => props.open,
  async (open) => {
    if (!open) return
    errors.value = {}
    umum.value = ''
    berkas.value = null
    const r = props.row
    Object.assign(isian, {
      nip: r?.nip ?? '',
      date_start: r?.date_start ?? '',
      date_end: r?.date_end ?? '',
      kategori: r ? String(r.kategori) : '',
      jenis_dinas: r?.jenis_dinas === 1 ? '1' : '0',
      affect_tukin: String(r?.affect_tukin ?? 1),
      alasan: r?.alasan ?? '',
      peserta: '',
    })
    if (r && r.kategori === props.opsi.kategori_dinas && r.jenis_dinas === 1) {
      try {
        const detail = await konketService.detail(r.id)
        const peserta = (detail.peserta ?? []).filter((p) => !p.pemohon)
        namaPeserta.value = Object.fromEntries(peserta.map((p) => [p.nip, `${p.nip} — ${p.nama_lengkap}`]))
        isian.peserta = peserta.map((p) => p.nip).join('\n')
      } catch {
        // Peserta tidak termuat → diisi ulang pengguna.
      }
    }
  },
  { immediate: true },
)

// Admin: nilai awal Pengaruh ke Tukin dari master jenis (K5a) saat jenis dipilih pada pengajuan baru.
watch(
  () => isian.kategori,
  (kategori) => {
    if (!admin.value || props.row) return
    const j = props.opsi.jenis.find((x) => String(x.kategori) === kategori)
    if (j) isian.affect_tukin = String(j.affect_tukin)
  },
)

// --- Peserta dinas gabungan (admin): pencarian nama/NIP, nilai tetap daftar NIP di `isian.peserta`.
const namaPeserta = ref<Record<string, string>>({})
const daftarPeserta = computed(() => pecahNip(isian.peserta))

function pecahNip(teks: string): string[] {
  return teks.split(/[\s,;]+/).map((n) => n.trim()).filter(Boolean)
}

async function cariPegawai(kata: string): Promise<HasilPegawai[]> {
  const hasil = await pegawaiService.list({ page: 1, per_page: 10, search: kata })
  return hasil.items.map((p) => ({ value: p.nip, label: `${p.nip} — ${[p.glr_awal, p.nama].filter(Boolean).join(' ')}${p.glr_akhir ? `, ${p.glr_akhir}` : ''}` }))
}

function tambahPeserta(nip: string, label: string): void {
  namaPeserta.value = { ...namaPeserta.value, [nip]: label }
  isian.peserta = [...new Set([...daftarPeserta.value, nip])].join('\n')
}

function hapusPeserta(nip: string): void {
  isian.peserta = daftarPeserta.value.filter((n) => n !== nip).join('\n')
}

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  const data: KonketIsian = {
    date_start: isian.date_start,
    date_end: isian.date_end,
    kategori: isian.kategori,
    alasan: isian.alasan,
  }
  if (admin.value && !props.row) data.nip = isian.nip.trim()
  if (admin.value) data.affect_tukin = isian.affect_tukin
  if (dinas.value) data.jenis_dinas = isian.jenis_dinas
  if (gabungan.value) data.peserta = daftarPeserta.value
  try {
    const row = props.row ? await konketService.update(props.row.id, data, berkas.value) : await konketService.create(data, berkas.value)
    emit('saved', row)
    emit('update:open', false)
  } catch (e) {
    if (isApiError(e) && e.status === 422 && e.errors) {
      errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v?.[0] ?? '']))
      const dikenal = ['nip', 'date_start', 'date_end', 'kategori', 'jenis_dinas', 'affect_tukin', 'alasan', 'peserta', 'file_bukti']
      umum.value = Object.entries(errors.value).filter(([k]) => !dikenal.includes(k)).map(([, v]) => v).join(' ')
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

const status = (k: string): 'default' | 'error' => (errors.value[k] ? 'error' : 'default')
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="busy" :open="open" @update:open="(v) => (v ? emit('update:open', true) : tutup())">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/50" />
      <UiDialogContent
        class="fixed left-1/2 top-1/2 z-50 max-h-[90vh] w-[calc(100%-2rem)] max-w-2xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-2xl bg-white p-6 shadow-panel focus:outline-none"
        data-testid="konket-dialog"
      >
        <div class="mb-5 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-h5 text-slate-900">{{ row ? 'Ubah' : 'Ajukan' }} Konfirmasi Ketidakhadiran</DialogTitle>
            <DialogDescription class="text-body2 text-slate-500">
              Tanggal minimal {{ tgl(opsi.tanggal_minimal) }}; data sebelum tanggal minimal tidak diterima sistem.
            </DialogDescription>
          </div>
          <DialogClose :disabled="busy" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <form class="grid grid-cols-1 gap-4 md:grid-cols-2" data-testid="konket-form" @submit.prevent="simpan">
          <div v-if="admin && !row" class="md:col-span-2" data-testid="konket-nip">
            <PegawaiPicker :nip="isian.nip" :error="errors.nip" @pilih="(nip) => (isian.nip = nip)" />
          </div>
          <UiTextField
            v-model="isian.date_start"
            type="date"
            label="Tanggal Mulai"
            required
            :state="status('date_start')"
            :help-text="errors.date_start"
            data-testid="konket-date-start"
          />
          <UiTextField
            v-model="isian.date_end"
            type="date"
            label="Tanggal Akhir"
            required
            :state="status('date_end')"
            :help-text="errors.date_end"
            data-testid="konket-date-end"
          />
          <UiSelect
            v-model="isian.kategori"
            class="md:col-span-2"
            label="Jenis Ketidakhadiran"
            placeholder="Pilih jenis..."
            :options="jenisOpsi"
            required
            :state="status('kategori')"
            :help-text="errors.kategori"
            data-testid="konket-kategori"
          />
          <UiRadioGroup
            v-if="dinas"
            v-model="isian.jenis_dinas"
            label="Jenis Dinas"
            :options="[
              { value: '0', label: 'Pribadi' },
              { value: '1', label: 'Gabungan' },
            ]"
            :state="status('jenis_dinas')"
            :help-text="errors.jenis_dinas"
          />
          <UiRadioGroup
            v-if="admin"
            v-model="isian.affect_tukin"
            label="Pengaruh ke Tukin"
            :options="[
              { value: '1', label: 'Ya (bebas potongan)' },
              { value: '2', label: 'Tidak (potongan tetap)' },
            ]"
            :state="status('affect_tukin')"
            :help-text="errors.affect_tukin"
          />
          <div v-if="gabungan" class="md:col-span-2" data-testid="konket-peserta">
            <template v-if="admin">
              <p class="mb-1 text-body2 font-medium text-slate-700">Peserta<span class="text-danger" aria-hidden="true"> *</span></p>
              <PencarianPegawai label="Cari peserta dinas" :cari="cariPegawai" :disabled="busy" @pilih="tambahPeserta" />
              <ul v-if="daftarPeserta.length > 0" class="mt-2 flex flex-wrap gap-2" data-testid="konket-peserta-daftar">
                <li v-for="n in daftarPeserta" :key="n" class="inline-flex items-center gap-1 rounded-full bg-slate-100 py-1 pl-3 pr-1 text-body2 text-slate-800">
                  {{ namaPeserta[n] ?? n }}
                  <button
                    type="button"
                    class="inline-flex h-5 w-5 items-center justify-center rounded-full hover:bg-slate-200"
                    :aria-label="`Hapus peserta ${namaPeserta[n] ?? n}`"
                    :disabled="busy"
                    @click="hapusPeserta(n)"
                  >
                    <X class="h-3 w-3" aria-hidden="true" />
                  </button>
                </li>
              </ul>
              <p v-if="errors.peserta" role="alert" class="mt-1 text-caption text-danger">{{ errors.peserta }}</p>
            </template>
            <UiTextarea v-else v-model="isian.peserta" label="Peserta (NIP, satu per baris)" required :rows="3" :error="errors.peserta" />
          </div>
          <UiTextarea v-model="isian.alasan" class="md:col-span-2" label="Alasan" required :rows="3" :error="errors.alasan" testid="konket-alasan" />
          <div class="md:col-span-2" data-testid="konket-berkas">
            <UiFileField
              :label="`Berkas Bukti${row?.ada_berkas ? ' (sudah ada; pilih untuk mengganti)' : ' *'}`"
              :allowed="EKSTENSI"
              @change="(f) => (berkas = f)"
            />
            <span v-if="errors.file_bukti" role="alert" class="mt-1 block text-caption text-danger">{{ errors.file_bukti }}</span>
          </div>

          <UiNotice v-if="umum" tone="danger" class="md:col-span-2" data-testid="konket-error">{{ umum }}</UiNotice>

          <div class="flex justify-end gap-2 md:col-span-2">
            <UiButton type="button" variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
            <UiButton type="submit" :loading="busy" data-testid="konket-simpan">Simpan</UiButton>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
