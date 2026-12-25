<script setup lang="ts">
/**
 * Form pengajuan / ubah cuti (PRD §6.11.1, §6.11.3). Form 2 kolom (`formLayout.ts`; 1 kolom ≤ 600 px) dengan komponen
 * custom `shared/ui`. Pilihan jenis, atasan langsung (readonly), PyB, dan ketua tim dari `GET cuti/opsi`; lama cuti,
 * tanggal akhir jenis Besar, hari libur, dan kuota dari kalkulator `POST cuti/hitung-lama` (`useHitungLama`, debounce
 * 300 ms) — FE TIDAK menghitung apa pun dan Simpan tidak dikunci hasilnya. Galat 422 ditampilkan per kolom.
 * Role 1: memilih pegawai (NIP) dan status 0/1; role 2/7: untuk diri sendiri.
 *
 * CR-248 (V5 Fase 4, Figma B-06..B-11, B-16): kerangka `UiFormDialog size="xl"` dengan `KalkulatorCutiPanel` di slot
 * `samping` (kanan ≥ 1024 px, turun ke bawah isi form di layar lebih sempit). Urutan isian IKUT LEGACY (CR-253 §2 / K-2):
 * Pegawai (admin) → Jenis → Lampiran → Status (admin) → Tgl Mulai → Durasi / Tgl Akhir → Telp → Alamat → Keterangan →
 * Atasan Langsung → Ketua Tim → PyB / info Eselon I. Atasan Langsung = isian V5 terkunci. Peringatan "Pejabat belum
 * memiliki akun aktif …" (D-12 b19-2, teks Figma B-11) bila `bisa_memproses` atasan langsung / PyB terpilih = false.
 * Selain itu ikut main: Tanggal Akhir Cuti Besar tidak dikunci, Ketua Tim tetap daftar centang, galat inline pesan server.
 * CR-304 (K-12): kartu data pegawai (`KartuPegawaiCuti`, dari `opsi.pegawai`) di atas form — role 2/7 kartu dirinya, form Ubah
 * kartu pemilik cuti. Super Admin: setelah pegawai dipilih kotak cari hilang, diganti kartu + "Ganti pegawai" (mengosongkan
 * isian yang bergantung pegawai, kotak cari kembali dan menerima fokus).
 */
import { computed, nextTick, reactive, ref, useTemplateRef, watch, type ComponentPublicInstance } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError, pesanGalatPermintaan, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiCheckbox, UiContentSkeleton, UiFileField, UiFormDialog, UiNotice, UiPencarianServer, UiRadioGroup, UiSelect, UiTextarea, UiTextField, type SaranServer } from '@/shared/ui'

import { BERKAS_BUKTI, DURASI_OPSI } from '../cutiJenis'
import { useHitungLama } from '../composables/useHitungLama'
import { cutiService } from '../services/cuti.service'
import type { CutiIsian, CutiItem, CutiOpsi } from '../types'

import KalkulatorCutiPanel from './KalkulatorCutiPanel.vue'
import KartuPegawaiCuti from './KartuPegawaiCuti.vue'
import PegawaiPicker from './PegawaiPicker.vue'

const props = defineProps<{ open: boolean; row: CutiItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: CutiItem] }>()

const KOLOM = [
  'nip',
  'status',
  'id_jenis_cuti',
  'tgl_mulai',
  'tgl_akhir',
  'durasi',
  'no_telp_saat_cuti',
  'alamat_saat_cuti',
  'keterangan',
  'nip_atasan_langsung',
  'nip_yang_menyetujui',
  'ketua_tim',
  'file_bukti',
  'lama_cuti',
]

const auth = useAuthStore()
const admin = computed(() => auth.role === Role.SUPER_ADMIN)

const opsi = ref<CutiOpsi | null>(null)
const memuatOpsi = ref(false)
const isian = reactive({
  nip: '',
  status: '0',
  id_jenis_cuti: '',
  tgl_mulai: '',
  tgl_akhir: '',
  durasi: '',
  no_telp_saat_cuti: '',
  alamat_saat_cuti: '',
  keterangan: '',
  nip_yang_menyetujui: '',
})
const ketuaTim = ref<string[]>([])
/** CR-316: nama ketua tim terpilih (dari hasil cari atau `ketua_tim_detail` saat ubah) — daftar penuh tidak lagi dimuat. */
const namaKetua = ref<Record<string, string>>({})
const berkas = ref<File | null>(null)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const formEl = ref<HTMLFormElement | null>(null)
const busy = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => ({ ...isian, ketua_tim: ketuaTim.value, file_bukti: berkas.value }),
  ikut: {
    id_jenis_cuti: ['tgl_mulai', 'tgl_akhir', 'durasi', 'lama_cuti', 'file_bukti'],
    tgl_mulai: ['tgl_akhir', 'durasi', 'lama_cuti'],
    tgl_akhir: ['tgl_mulai', 'lama_cuti'],
    durasi: ['tgl_mulai', 'tgl_akhir', 'lama_cuti'],
  },
})

const edit = computed(() => props.row !== null)
const jenisDipilih = computed(() => opsi.value?.jenis_cuti.find((j) => String(j.id_jenis_cuti) === isian.id_jenis_cuti) ?? null)
const pakaiDurasi = computed(() => jenisDipilih.value?.pakai_durasi ?? false)
const lampiranWajib = computed(() => jenisDipilih.value?.lampiran_wajib ?? false)
const siapKalkulator = computed(() => props.open && opsi.value !== null)
const nipKalkulator = computed(() => (admin.value ? isian.nip.trim() : ''))
const idRiwayat = computed(() => props.row?.id ?? null)
const kalkulator = useHitungLama(isian, { aktif: siapKalkulator, pakaiDurasi, nip: nipKalkulator, idRiwayatCuti: idRiwayat })

const jenisOpsi = computed(() => (opsi.value?.jenis_cuti ?? []).map((j) => ({ value: String(j.id_jenis_cuti), label: j.nama_jenis_cuti })))
const pybOpsi = computed(() => (opsi.value?.pyb ?? []).map((p) => ({ value: p.nip, label: p.jabatan ? `${p.nama} — ${p.jabatan}` : p.nama })))
const tampilPejabat = computed(() => opsi.value !== null && !opsi.value.eselon_i)
const tampilPyb = computed(() => tampilPejabat.value && (opsi.value?.pyb.length ?? 0) > 0)
/** CR-316: ketua tim terpilih (nip + nama) untuk daftar centang di bawah kotak cari. */
const ketuaTerpilih = computed(() => ketuaTim.value.map((nip) => ({ nip, nama: namaKetua.value[nip] ?? nip })))

async function cariKetua(kata: string): Promise<SaranServer[]> {
  const hasil = await cutiService.ketuaTim(kata)
  for (const k of hasil) namaKetua.value[k.nip] = k.nama
  return hasil.map((k) => ({ value: k.nip, label: `${k.nama} (${k.nip})` }))
}
/** CR-304: kartu tampil bila opsi memuat pegawai; Super Admin (tambah) hanya setelah memilih pegawai. */
const kartuPegawai = computed(() => (opsi.value?.pegawai && (!admin.value || edit.value || isian.nip !== '') ? opsi.value.pegawai : null))
const tampilPicker = computed(() => admin.value && !edit.value && kartuPegawai.value === null)
const picker = useTemplateRef<ComponentPublicInstance>('picker')
const bisaDiisi = computed(() => opsi.value !== null && opsi.value.can_create)
/** D-12 b19-2: atasan langsung atau PyB terpilih belum punya akun aktif (`bisa_memproses` dari server). */
const pejabatTanpaAkun = computed(() => {
  const o = opsi.value
  if (!o || !tampilPejabat.value) return false
  const pyb = o.pyb.find((p) => p.nip === isian.nip_yang_menyetujui)
  return (o.atasan_langsung !== null && !o.atasan_langsung.bisa_memproses) || (tampilPyb.value && pyb !== undefined && !pyb.bisa_memproses)
})
const atasanTeks = computed(() => {
  const a = opsi.value?.atasan_langsung
  return a ? (a.jabatan ? `${a.nama} — ${a.jabatan}` : a.nama) : ''
})

function reset(): void {
  opsi.value = null
  errors.value = {}
  umum.value = ''
  berkas.value = null
  namaKetua.value = {}
  ketuaTim.value = []
  Object.assign(isian, {
    nip: '',
    status: '0',
    id_jenis_cuti: '',
    tgl_mulai: '',
    tgl_akhir: '',
    durasi: '',
    no_telp_saat_cuti: '',
    alamat_saat_cuti: '',
    keterangan: '',
    nip_yang_menyetujui: '',
  })
}

/** CR-362: jawaban untuk dialog/pegawai yang sudah berganti dibuang. */
let sesi = 0
let urutOpsi = 0

async function muatOpsi(nip?: string): Promise<void> {
  const saya = ++urutOpsi
  memuatOpsi.value = true
  umum.value = ''
  try {
    const o = await cutiService.opsi(nip)
    if (saya !== urutOpsi) return
    opsi.value = o
    if (!isian.nip_yang_menyetujui && o.pyb.length === 1) isian.nip_yang_menyetujui = o.pyb[0]!.nip
  } catch (e) {
    if (saya !== urutOpsi) return
    opsi.value = null
    umum.value = pesanGalatPermintaan(e)
  } finally {
    if (saya === urutOpsi) memuatOpsi.value = false
  }
}

watch(
  () => props.open,
  async (open) => {
    const saya = ++sesi
    urutOpsi++
    memuatOpsi.value = false
    if (!open) return
    reset()
    const r = props.row
    if (r) {
      try {
        const d = await cutiService.detail(r.id)
        if (saya !== sesi) return
        Object.assign(isian, {
          nip: d.nip,
          id_jenis_cuti: String(d.id_jenis_cuti),
          tgl_mulai: d.tgl_mulai,
          tgl_akhir: d.tgl_akhir,
          no_telp_saat_cuti: d.no_telp_saat_cuti,
          alamat_saat_cuti: d.alamat_saat_cuti,
          keterangan: d.keterangan,
          nip_yang_menyetujui: d.nip_yang_menyetujui ?? '',
        })
        ketuaTim.value = d.ketua_tim_detail.map((k) => k.nip)
        namaKetua.value = Object.fromEntries(d.ketua_tim_detail.map((k) => [k.nip, k.nama]))
      } catch (e) {
        if (saya !== sesi) return
        umum.value = describeApiError(e).message
        return
      }
      await muatOpsi(admin.value ? r.nip : undefined)
    } else if (!admin.value) {
      await muatOpsi()
    }
  },
  { immediate: true },
)

/** Pemilih pegawai (role 1): memilih saran memuat `cuti/opsi?nip=`; mengetik ulang mengosongkan NIP terpilih. */
function onPilihPegawai(nip: string): void {
  isian.nip = nip
  if (nip !== '') void muatOpsi(nip)
}

/** CR-304 K-12: pilih ulang pegawai — kosongkan semua isian yang bergantung pegawai, kotak cari kembali + fokus. */
async function gantiPegawai(): Promise<void> {
  reset()
  await nextTick()
  const el = picker.value?.$el as HTMLElement | undefined
  el?.querySelector<HTMLInputElement>('input')?.focus()
}

function pilihKetua(nip: string, dipilih: boolean): void {
  ketuaTim.value = dipilih ? [...new Set([...ketuaTim.value, nip])] : ketuaTim.value.filter((n) => n !== nip)
}

function isianKirim(): CutiIsian {
  const data: CutiIsian = {
    id_jenis_cuti: isian.id_jenis_cuti,
    tgl_mulai: isian.tgl_mulai,
    no_telp_saat_cuti: isian.no_telp_saat_cuti,
    alamat_saat_cuti: isian.alamat_saat_cuti,
    keterangan: isian.keterangan,
    ketua_tim: ketuaTim.value,
  }
  if (pakaiDurasi.value) data.durasi = isian.durasi
  else data.tgl_akhir = isian.tgl_akhir
  const o = opsi.value
  if (o && tampilPejabat.value) {
    if (o.atasan_langsung) data.nip_atasan_langsung = o.atasan_langsung.nip
    if (tampilPyb.value) data.nip_yang_menyetujui = isian.nip_yang_menyetujui
  }
  if (admin.value) {
    data.nip = isian.nip.trim()
    // CR-362: status hanya berlaku saat menambah; ubah selalu tetap pengajuan.
    if (!edit.value) data.status = isian.status
  }
  return data
}

async function simpan(): Promise<void> {
  errors.value = {}
  umum.value = ''
  if (lampiranWajib.value && !edit.value && !berkas.value) {
    errors.value = { file_bukti: 'Lampiran bukti wajib untuk jenis cuti ini.' }
    return
  }
  busy.value = true
  try {
    const item = props.row ? await cutiService.update(props.row.id, isianKirim(), berkas.value) : await cutiService.create(isianKirim(), berkas.value)
    emit('saved', item)
    emit('update:open', false)
  } catch (e) {
    const v = splitValidationErrors(e, KOLOM)
    errors.value = v.fields
    // CR-355 (T-06): galat kolom yang isiannya tidak tampil (mis. tidak ada pejabat penyetuju) naik ke pesan atas form.
    await nextTick()
    const tersembunyi = Object.entries(v.fields).filter(([k]) => !formEl.value?.querySelector(`[data-field="${k}"]`)).map(([, m]) => m)
    const pesanUmum = [...v.general, ...tersembunyi]
    umum.value = pesanUmum.length ? pesanUmum.join(' ') : Object.keys(v.fields).length ? '' : describeApiError(e).message
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const state = (k: string): 'default' | 'error' => (errors.value[k] || kalkulator.galat.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || kalkulator.galat.value[k] || undefined
/** Rincian saldo sudah tertulis di Kalkulator Cuti: di isian cukup ringkas, supaya pesan sama tidak tampil dua kali (CR-389, U-37). */
const pesanLama = computed(() => {
  const kuota = kalkulator.hasil.value?.kuota
  const teks = pesan('lama_cuti')
  return teks && kuota && !kuota.cukup && kuota.pesan === teks ? 'Sisa cuti tidak mencukupi. Rinciannya ada di Kalkulator Cuti.' : teks
})
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${edit ? 'Ubah' : 'Ajukan'} Cuti`"
    description="Lama cuti dan sisa kuota dihitung oleh sistem; keputusan akhir tetap pada validasi server saat disimpan."
    size="xl"
    samping-label="Kalkulator Cuti"
    testid="cuti-form-dialog"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <UiContentSkeleton v-if="memuatOpsi" varian="form" class="py-6" data-testid="cuti-form-memuat" />

    <form v-else id="cuti-form" ref="formEl" :class="FORM_GRID_CLASS" novalidate data-testid="cuti-form" @submit.prevent="simpan">
      <UiNotice v-if="umum" appearance="v5" tone="danger" :class="FORM_WIDE_CLASS" role="alert" data-testid="cuti-form-error">{{ umum }}</UiNotice>
      <UiNotice v-if="bisaDiisi && opsi?.pesan_tanpa_pejabat && !umum.includes(opsi.pesan_tanpa_pejabat)" appearance="v5" tone="warning" :class="FORM_WIDE_CLASS" data-testid="cuti-tanpa-pejabat">
        {{ opsi.pesan_tanpa_pejabat }}
      </UiNotice>

      <PegawaiPicker v-if="tampilPicker" ref="picker" :class="FORM_WIDE_CLASS" :nip="isian.nip" :error="errors.nip" data-field="nip" @pilih="onPilihPegawai" />
      <KartuPegawaiCuti v-else-if="kartuPegawai" :class="FORM_WIDE_CLASS" :pegawai="kartuPegawai" :saldo="opsi?.saldo ?? null" :data-field="admin && !edit ? 'nip' : undefined">
        <template v-if="admin && !edit" #aksi>
          <UiButton appearance="ghost" size="sm" variant="secondary" :disabled="busy" data-testid="cuti-ganti-pegawai" @click="gantiPegawai">Ganti pegawai</UiButton>
        </template>
      </KartuPegawaiCuti>
      <span v-if="!tampilPicker && errors.nip" data-field="nip" role="alert" :class="[FORM_WIDE_CLASS, 'text-caption text-danger']" data-testid="cuti-nip-error">{{ errors.nip }}</span>

      <UiNotice v-if="opsi && !bisaDiisi" appearance="v5" tone="warning" :class="FORM_WIDE_CLASS" data-testid="cuti-tidak-bisa">
        {{ opsi.pesan_tidak_bisa ?? 'Tidak ada jenis cuti yang dapat diajukan untuk pegawai ini.' }}
      </UiNotice>

      <template v-if="opsi && bisaDiisi">
        <UiSelect
          v-model="isian.id_jenis_cuti"
          :class="FORM_WIDE_CLASS"
          label="Jenis Cuti"
          placeholder="Pilih jenis cuti..."
          :options="jenisOpsi"
          required
          :state="state('id_jenis_cuti')"
          :help-text="pesan('id_jenis_cuti')"
          data-field="id_jenis_cuti"
          data-testid="cuti-jenis"
        />

        <div :class="FORM_WIDE_CLASS" data-field="file_bukti">
          <UiFileField
            :label="lampiranWajib && !edit ? 'Lampiran Bukti *' : 'Lampiran Bukti'"
            :allowed="[...BERKAS_BUKTI.allowed]"
            :hint="lampiranWajib && !edit ? 'Wajib untuk jenis cuti ini.' : 'Opsional.'"
            appearance="dropzone"
            @change="(f) => (berkas = f)"
          />
          <span v-if="errors.file_bukti" role="alert" class="mt-1 block text-caption text-danger" data-testid="cuti-file-error">{{ errors.file_bukti }}</span>
        </div>

        <UiRadioGroup
          v-if="admin && !edit"
          v-model="isian.status"
          label="Status Pengajuan"
          :options="[
            { value: '0', label: 'Diajukan (menunggu persetujuan)' },
            { value: '1', label: 'Langsung disetujui' },
          ]"
          :state="state('status')"
          :help-text="pesan('status')"
          :class="FORM_WIDE_CLASS"
          data-field="status"
        />

        <UiTextField
          v-model="isian.tgl_mulai"
          type="date"
          label="Tanggal Mulai"
          appearance="v5"
          required
          :state="state('tgl_mulai')"
          :help-text="pesan('tgl_mulai')"
          data-field="tgl_mulai"
          data-testid="cuti-tgl-mulai"
        />
        <UiSelect
          v-if="pakaiDurasi"
          v-model="isian.durasi"
          label="Durasi"
          placeholder="Pilih durasi..."
          :options="DURASI_OPSI"
          required
          :state="state('durasi')"
          :help-text="pesan('durasi')"
          data-field="durasi"
          data-testid="cuti-durasi"
        />
        <UiTextField
          v-else
          v-model="isian.tgl_akhir"
          type="date"
          label="Tanggal Akhir"
          appearance="v5"
          required
          :state="state('tgl_akhir')"
          :help-text="pesan('tgl_akhir')"
          data-field="tgl_akhir"
          data-testid="cuti-tgl-akhir"
        />
        <p v-if="state('lama_cuti') === 'error'" role="alert" class="text-caption text-danger" :class="FORM_WIDE_CLASS" data-testid="cuti-lama-error">
          {{ pesanLama }}
        </p>

        <UiTextField
          v-model="isian.no_telp_saat_cuti"
          label="No. Telepon Saat Cuti"
          appearance="v5"
          required
          inputmode="tel"
          :state="state('no_telp_saat_cuti')"
          :help-text="pesan('no_telp_saat_cuti')"
          data-field="no_telp_saat_cuti"
          data-testid="cuti-telp"
        />
        <UiTextField
          v-model="isian.alamat_saat_cuti"
          label="Alamat Saat Cuti"
          appearance="v5"
          required
          :state="state('alamat_saat_cuti')"
          :help-text="pesan('alamat_saat_cuti')"
          data-field="alamat_saat_cuti"
          data-testid="cuti-alamat"
        />
        <UiTextarea
          v-model="isian.keterangan"
          :class="FORM_WIDE_CLASS"
          label="Keterangan"
          required
          :rows="3"
          :error="errors.keterangan"
          data-field="keterangan"
          testid="cuti-keterangan"
        />

        <template v-if="tampilPejabat">
          <div v-if="opsi.atasan_langsung" :class="FORM_WIDE_CLASS" data-field="nip_atasan_langsung" data-testid="cuti-atasan">
            <UiTextField :model-value="atasanTeks" label="Atasan Langsung" appearance="v5" disabled readonly />
            <span v-if="errors.nip_atasan_langsung" role="alert" class="mt-1 block text-caption text-danger">{{ errors.nip_atasan_langsung }}</span>
          </div>
        </template>

        <fieldset :class="FORM_WIDE_CLASS" data-field="ketua_tim" data-testid="cuti-ketua-tim">
          <legend class="mb-1.5 text-body2 font-medium text-slate-700">Tembusan Ketua Tim (opsional)</legend>
          <!-- CR-316: cari di server (min. 3 huruf, maks. 20 hasil); memilih saran menambah ke daftar terpilih di bawah. -->
          <UiPencarianServer
            :cari="cariKetua"
            label="Cari ketua tim"
            placeholder="Cari nama atau NIP"
            kosongkan-setelah-pilih
            teks-petunjuk="Ketik minimal 3 huruf NIP atau nama pegawai."
            teks-memuat="Mencari pegawai..."
            teks-kosong="Tidak ada ketua tim yang cocok."
            teks-galat="Pencarian pegawai gagal. Coba lagi."
            testid="cuti-ketua-cari"
            @pilih="(nip) => pilihKetua(String(nip), true)"
          />
          <ul v-if="ketuaTerpilih.length > 0" class="scrollbar-slim mt-2 max-h-40 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2" data-testid="cuti-ketua-terpilih">
            <li v-for="k in ketuaTerpilih" :key="k.nip">
              <UiCheckbox :model-value="true" :label="`${k.nama} (${k.nip})`" @update:model-value="(v) => pilihKetua(k.nip, v)" />
            </li>
          </ul>
          <p class="mt-1 text-caption text-slate-500" data-testid="cuti-ketua-jumlah">{{ ketuaTim.length }} dipilih</p>
          <span v-if="errors.ketua_tim" role="alert" class="mt-1 block text-caption text-danger">{{ errors.ketua_tim }}</span>
        </fieldset>

        <template v-if="tampilPejabat">
          <UiSelect
            v-if="tampilPyb"
            v-model="isian.nip_yang_menyetujui"
            :class="FORM_WIDE_CLASS"
            label="Pejabat yang Menyetujui"
            placeholder="Pilih pejabat..."
            :options="pybOpsi"
            required
            :state="state('nip_yang_menyetujui')"
            :help-text="pesan('nip_yang_menyetujui')"
            data-field="nip_yang_menyetujui"
            data-testid="cuti-pyb"
          />
          <UiNotice v-if="pejabatTanpaAkun" appearance="v5" tone="warning" title="Perhatian" :class="FORM_WIDE_CLASS" data-testid="cuti-pejabat-tanpa-akun">
            Pejabat belum memiliki akun aktif; permohonan akan diteruskan ke admin
          </UiNotice>
        </template>
        <UiNotice v-else appearance="v5" tone="info" :class="FORM_WIDE_CLASS" data-field="eselon_i" data-testid="cuti-eselon-i">
          Pengajuan pejabat Eselon I diproses admin atas nama Menteri.
        </UiNotice>
      </template>
    </form>

    <template v-if="opsi && bisaDiisi && !memuatOpsi" #samping>
      <KalkulatorCutiPanel
        :hasil="kalkulator.hasil.value"
        :memuat="kalkulator.memuat.value"
        :galat-umum="kalkulator.galatUmum.value"
        :tampilkan-tgl-akhir="pakaiDurasi"
      />
    </template>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" appearance="soft" variant="secondary" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="cuti-form" :loading="busy" :disabled="!bisaDiisi || memuatOpsi" data-testid="cuti-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>
</template>
