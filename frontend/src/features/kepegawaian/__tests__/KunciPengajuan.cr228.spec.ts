/**
 * CR-228 FE (kunci pengajuan per field, putusan Horii 07-12-2026 K1–K5): isian terkunci di form Data Umum, pemetaan galat
 * kelompok → isian, proses pengajuan mengirim `versi` + 409/404 → toast & muat ulang, antrean menampilkan kolom diajukan,
 * dan aksi riwayat baris Menunggu (Edit terkunci; lampiran/anak hanya terbuka untuk pemilik, S-2).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({
  pegawaiService: { updateBiodata: vi.fn(), pengajuan: vi.fn(), prosesPengajuan: vi.fn(), fotoPengajuan: vi.fn() },
}))
vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { tabs: vi.fn(), list: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn(), unduhKolomBerkas: vi.fn(), pratinjau: vi.fn() } }
})
vi.mock('../riwayat/anak.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/anak.service')>()
  return { ...actual, anakService: { list: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn() } }
})
vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn(), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import DataUmumForm from '../components/DataUmumForm.vue'
import PengajuanBiodataDialog from '../components/PengajuanBiodataDialog.vue'
import { isianTerkunci, KETERANGAN_DIAJUKAN, pecahGalatKelompok, petaKunci } from '../kunciPengajuan'
import keluargaCfg from '../riwayat/jenis/keluarga'
import pendidikan from '../riwayat/jenis/pendidikan'
import { anakService } from '../riwayat/anak.service'
import { lampiranService } from '../services/lampiran.service'
import { D, R, T, type RiwayatJenisConfig } from '../riwayat/riwayat.config'
import { riwayatService } from '../riwayat/riwayat.service'
import RiwayatTabHost from '../riwayat/RiwayatTabHost.vue'
import { pegawaiService } from '../services/pegawai.service'

import { apiError, descriptor, NIP, pegawaiDetail, pendidikanRow } from './fixtures'

const svc = vi.mocked(pegawaiService)
const riwayat = vi.mocked(riwayatService)
const lampiranSvc = vi.mocked(lampiranService)
const anakSvc = vi.mocked(anakService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  for (const fn of Object.values(svc)) fn.mockReset()
  for (const fn of Object.values(riwayat)) fn.mockReset()
  for (const fn of Object.values(lampiranSvc)) fn.mockReset()
  for (const fn of Object.values(anakSvc)) fn.mockReset()
  lampiranSvc.list.mockResolvedValue([])
  useToast().clear()
})

const lengkap = (extra: Parameters<typeof pegawaiDetail>[2] = {}) =>
  pegawaiDetail([], { npwp: '11', bpjs_kes: '22', no_taspen: '33', jenis_kerabat: 'Orang Tua', no_telp_kerabat: '44', ada_foto: true }, extra)

describe('kunciPengajuan — pemetaan kelompok → isian', () => {
  it('petaKunci memberi keterangan sesuai hak ubah langsung', () => {
    expect(petaKunci(['agama'], ['id_agama', 'email'])).toEqual({ id_agama: 'Sedang ditinjau admin' })
    expect(petaKunci(['agama'], ['id_agama', 'email'], KETERANGAN_DIAJUKAN)).toEqual({ id_agama: 'Sedang diajukan pegawai' })
  })

  it('kelompok berisi beberapa isian dan kelompok bernama sama dengan isian', () => {
    expect([...isianTerkunci(['tempat_lahir', 'npwp'])].sort()).toEqual(
      ['id_kabupaten_kota_lahir', 'id_provinsi_lahir', 'kabupaten_kota_lahir_lain', 'npwp', 'provinsi_lahir_lain'].sort(),
    )
    expect([...isianTerkunci(['agama', 'jenis_pegawai'])].sort()).toEqual(['id_agama', 'id_jenis_pegawai'])
    expect(isianTerkunci(null).size).toBe(0)
  })

  it('pecahGalatKelompok: kelompok → isian pertama di form; kunci tak dikenal (biodata) → umum', () => {
    const hasil = pecahGalatKelompok(
      { tempat_lahir: 'A', agama: 'B', npwp: 'C', biodata: 'Tidak ada perubahan yang diajukan.' },
      ['id_provinsi_lahir', 'id_kabupaten_kota_lahir', 'id_agama', 'npwp'],
    )
    expect(hasil.fields).toEqual({ id_provinsi_lahir: 'A', id_agama: 'B', npwp: 'C' })
    expect(hasil.general).toEqual(['Tidak ada perubahan yang diajukan.'])
  })

  it('pecahGalatKelompok: pesan kedua untuk isian yang sama tidak dibuang (masuk umum)', () => {
    const hasil = pecahGalatKelompok({ id_agama: 'A', agama: 'B' }, ['id_agama'])
    expect(hasil.fields).toEqual({ id_agama: 'A' })
    expect(hasil.general).toEqual(['B'])
  })
})

describe('DataUmumForm — isian terkunci (CR-228)', () => {
  async function mountForm(role: RoleCode, detail: ReturnType<typeof lengkap>) {
    loginAs(role)
    const wrapper = mount(DataUmumForm, { props: { detail }, global: { plugins: [createShellRouter()] }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }
  /** Kirim form Super Admin: CR-239 (P-15) simpan langsung dikonfirmasi dulu → klik "Ya, simpan" bila dialog muncul. */
  async function submit(): Promise<void> {
    q('[data-testid="data-umum-form"] form')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    // Validasi VeeValidate asinkron: dialog muncul sesudahnya (atau tidak sama sekali bila validasi klien gagal).
    const cariYa = () => [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.includes('Ya, simpan'))
    try {
      await vi.waitFor(() => expect(cariYa()).toBeDefined(), { timeout: 1500 })
    } catch {
      return
    }
    cariYa()?.click()
    await flushPromises()
  }

  it('isian di kolom_terkunci dinonaktifkan + "Sedang diajukan pegawai"; isian lain tetap aktif; payload memakai nilai aktif', async () => {
    svc.updateBiodata.mockResolvedValue({ jalur: 'langsung', pegawai: lengkap(), pengajuan: null })
    await mountForm(Role.SUPER_ADMIN, lengkap({ kolom_terkunci: ['npwp', 'tempat_lahir'] }))

    const npwp = q<HTMLInputElement>('[data-field="npwp"] input, input[data-field="npwp"]')
    expect(npwp?.disabled).toBe(true)
    // CR-239: keterangan kunci = UiFieldMarker di bawah isian.
    expect(q('[data-testid="data-umum-penanda-npwp"]')?.textContent?.trim()).toBe('Sedang diajukan pegawai')
    expect(q('[data-testid="data-umum-penanda-id_provinsi_lahir"]')?.textContent?.trim()).toBe('Sedang diajukan pegawai')
    expect(q<HTMLInputElement>('[data-field="no_hp"] input, input[data-field="no_hp"]')?.disabled).toBe(false)

    const hp = q<HTMLInputElement>('[data-field="no_hp"] input, input[data-field="no_hp"]')
    if (!hp) throw new Error('no_hp tidak ada')
    hp.value = '0812-5555'
    hp.dispatchEvent(new Event('input'))
    await flushPromises()
    await submit()

    await vi.waitFor(() => expect(svc.updateBiodata).toHaveBeenCalledTimes(1))
    expect(svc.updateBiodata.mock.calls[0]?.[1]).toMatchObject({ npwp: '11', no_hp: '0812-5555' })
  })

  it('tanpa kolom_terkunci: tidak ada isian terkunci', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    expect(q<HTMLInputElement>('[data-field="npwp"] input, input[data-field="npwp"]')?.disabled).toBe(false)
    expect(document.body.textContent).not.toContain('Sedang ditinjau admin')
    expect(document.body.textContent).not.toContain('Sedang diajukan pegawai')
  })

  it('foto terkunci → dropzone diganti keterangan dan foto tidak wajib', async () => {
    await mountForm(Role.SUPER_ADMIN, pegawaiDetail([], { npwp: '11', bpjs_kes: '22', no_taspen: '33', jenis_kerabat: 'Orang Tua', no_telp_kerabat: '44', ada_foto: false }, { kolom_terkunci: ['foto'] }))
    expect(q('[data-testid="data-umum-foto-terkunci"]')?.textContent).toContain('Sedang diajukan pegawai')
    expect(q('[data-testid="data-umum-berkas-0"]')).toBeNull()
  })

  it('foto terkunci + errors.foto dari server → masuk galat umum (slot foto tidak tampil)', async () => {
    svc.updateBiodata.mockRejectedValue(apiError(422, { foto: ['Foto sedang ditinjau admin (pengajuan #3).'] }))
    await mountForm(Role.SUPER_ADMIN, pegawaiDetail([], { npwp: '11', bpjs_kes: '22', no_taspen: '33', jenis_kerabat: 'Orang Tua', no_telp_kerabat: '44', ada_foto: true }, { kolom_terkunci: ['foto'] }))
    await submit()
    await vi.waitFor(() => expect(q('[data-testid="data-umum-general-error"]')?.textContent ?? '').toContain('pengajuan #3'))
  })

  it('isian wajib yang terkunci dan kosong di data aktif tidak memblokir pengajuan isian lain', async () => {
    svc.updateBiodata.mockResolvedValue({ jalur: 'langsung', pegawai: lengkap(), pengajuan: null })
    await mountForm(Role.SUPER_ADMIN, pegawaiDetail([], { npwp: '', bpjs_kes: '22', no_taspen: '33', jenis_kerabat: 'Orang Tua', no_telp_kerabat: '44', ada_foto: true }, { kolom_terkunci: ['npwp'] }))
    await submit()
    await vi.waitFor(() => expect(svc.updateBiodata).toHaveBeenCalledTimes(1))
  })

  it('422 dengan KUNCI KELOMPOK → galat inline di isian form; tanpa_perubahan (errors.biodata) → galat umum', async () => {
    svc.updateBiodata.mockRejectedValue(
      apiError(422, {
        tempat_lahir: ['Tempat lahir sedang ditinjau admin (pengajuan #7). Tunggu hingga disetujui atau ditolak.'],
        agama: ['Agama sedang ditinjau admin (pengajuan #8). Tunggu hingga disetujui atau ditolak.'],
        biodata: ['Tidak ada perubahan yang diajukan.'],
      }),
    )
    await mountForm(Role.SUPER_ADMIN, lengkap())
    await submit()

    await vi.waitFor(() => expect(q('[data-field="id_provinsi_lahir"]')?.textContent ?? '').toContain('pengajuan #7'))
    expect(q('[data-field="id_agama"]')?.textContent).toContain('pengajuan #8')
    expect(q('[data-testid="data-umum-general-error"]')?.textContent).toContain('Tidak ada perubahan yang diajukan.')
  })
})

describe('PengajuanBiodataDialog — versi, 409 & 404 (CR-228)', () => {
  const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
  const detailPengajuan = {
    pengajuan: { ...menunggu, nip: NIP, nama: 'Budi', ada_foto: false, versi: '2026-12-07 10:00:00', kolom_diajukan: ['no_hp'], label_kolom: ['No. HP'] },
    pegawai: { nip: NIP, nama: 'Budi', ada_foto: false, email: null },
    perubahan: [{ kolom: 'no_hp', lama: '0811', baru: '0822' }],
    can_process: true,
  }

  async function mountDialog() {
    svc.pengajuan.mockResolvedValue(detailPengajuan)
    const wrapper = mount(PengajuanBiodataDialog, { props: { open: true, mode: 'setujui', idHist: 9, nama: 'Budi' }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }
  const konfirmasi = async (): Promise<void> => {
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
  }

  it('proses mengirim versi dari detail', async () => {
    svc.prosesPengajuan.mockResolvedValue({ ...detailPengajuan, pengajuan: { ...detailPengajuan.pengajuan, flag_update: 3 }, can_process: false })
    const wrapper = await mountDialog()
    await konfirmasi()
    await vi.waitFor(() => expect(svc.prosesPengajuan).toHaveBeenCalledWith(9, expect.objectContaining({ aksi: 'setujui', versi: '2026-12-07 10:00:00' })))
    expect(wrapper.emitted('processed')).toHaveLength(1)
  })

  it('409 → toast berpesan server, dialog ditutup, stale dipancarkan', async () => {
    svc.prosesPengajuan.mockRejectedValue({ ...apiError(409), message: 'Pengajuan ini sudah diproses atau tidak lagi berlaku.' })
    const wrapper = await mountDialog()
    await konfirmasi()
    await vi.waitFor(() => expect(wrapper.emitted('stale')).toHaveLength(1))
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
    expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan ini sudah diproses atau tidak lagi berlaku.')
    expect(wrapper.emitted('processed')).toBeUndefined()
  })

  it('CR-240 R1: tombol proses nonaktif selama detail dimuat — tidak pernah mengirim versi null', async () => {
    let selesai!: (v: typeof detailPengajuan) => void
    svc.pengajuan.mockReturnValue(new Promise((r) => (selesai = r)))
    const wrapper = mount(PengajuanBiodataDialog, { props: { open: true, mode: 'setujui', idHist: 9, nama: 'Budi' }, attachTo: document.body })
    await flushPromises()
    expect(q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.disabled).toBe(true)
    await konfirmasi()
    expect(svc.prosesPengajuan).not.toHaveBeenCalled()

    selesai(detailPengajuan)
    await flushPromises()
    expect(q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.disabled).toBe(false)
    expect(wrapper.emitted('processed')).toBeUndefined()
  })

  it('CR-240 R1: detail dikosongkan saat idHist berganti — versi baris lain tidak terbawa selama detail baru dimuat', async () => {
    svc.pengajuan.mockResolvedValueOnce(detailPengajuan)
    const wrapper = mount(PengajuanBiodataDialog, { props: { open: true, mode: 'setujui', idHist: 9, nama: 'Budi' }, attachTo: document.body })
    await flushPromises()
    expect(q('[data-testid="perubahan-biodata"]')).not.toBeNull()

    svc.pengajuan.mockReturnValue(new Promise(() => undefined))
    await wrapper.setProps({ idHist: 10, nama: 'Sari' })
    await flushPromises()
    expect(q('[data-testid="perubahan-biodata"]')).toBeNull()
    expect(q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.disabled).toBe(true)
    await konfirmasi()
    expect(svc.prosesPengajuan).not.toHaveBeenCalled()
  })

  it('CR-240 R1: 404 saat membuka (pengajuan sudah ditarik) → toast + dialog ditutup + stale', async () => {
    svc.pengajuan.mockRejectedValue({ ...apiError(404), message: 'Pengajuan tidak ditemukan.' })
    const wrapper = mount(PengajuanBiodataDialog, { props: { open: true, mode: 'setujui', idHist: 9, nama: 'Budi' }, attachTo: document.body })
    await vi.waitFor(() => expect(wrapper.emitted('stale')).toHaveLength(1))
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
    expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan tidak ditemukan.')
    expect(q('[data-testid="approval-error"]')).toBeNull()
  })

  it('CR-240 R1: galat selain 404 saat membuka tetap tampil di dialog (tanpa stale)', async () => {
    svc.pengajuan.mockRejectedValue(apiError(500))
    const wrapper = mount(PengajuanBiodataDialog, { props: { open: true, mode: 'setujui', idHist: 9, nama: 'Budi' }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.emitted('stale')).toBeUndefined()
    expect(q('[data-testid="approval-error"]')).not.toBeNull()
  })

  it('404 (pengajuan ditarik) → toast + stale', async () => {
    svc.prosesPengajuan.mockRejectedValue({ ...apiError(404), message: 'Pengajuan tidak ditemukan.' })
    const wrapper = await mountDialog()
    await konfirmasi()
    await vi.waitFor(() => expect(wrapper.emitted('stale')).toHaveLength(1))
    expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan tidak ditemukan.')
  })
})

// CR-240: antrean biodata pindah ke Butuh Approval; ujinya ada di `notifikasi/__tests__/AntreanApprovalTabel.spec.ts`.

describe('Riwayat — aksi baris Menunggu (CR-228 K4, S-2)', () => {
  const uji: RiwayatJenisConfig = {
    ...pendidikan,
    fields: [R('id_jenjang_pendidikan', 'Jenjang Pendidikan', 'jenjang-pendidikan', { required: true }), T('no_ijazah', 'Nomor Ijazah'), D('tgl_lulus', 'Tanggal Lulus', { required: true })],
    lampiran: [{ id_riwayat: 14, label: 'Ijazah', wajib: false, batas_mb: 5, ekstensi: ['pdf'] }],
    kelolaAnak: true,
    pilihStatusSaatUbah: undefined,
  }

  function akun(level: RoleCode): User {
    return { id_pengguna: 1, nip: null, username: 'akun', name: 'Akun', email: null, user_level: level, id_unit: null, id_satker: null, status: '1', last_login_at: null, created_at: null, updated_at: null }
  }

  async function mountTab(role: RoleCode, rows: ReturnType<typeof pendidikanRow>[], desc: Parameters<typeof descriptor>[2] = {}) {
    useAuthStore().setSession(akun(role))
    riwayat.list.mockResolvedValue(rows)
    const wrapper = mount(RiwayatTabHost, { props: { nip: NIP, descriptor: descriptor(uji.jenis, uji.title, desc), config: uji }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }
  const disabled = (acts: { key: string; disabled: boolean }[]) => Object.fromEntries(acts.map((a) => [a.key, a.disabled]))

  it('admin (role 1/3): hanya Edit terkunci pada baris Menunggu; Lampiran, Anak, Berkas tetap AKTIF (admin harus bisa melihat sebelum memutus)', async () => {
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER]) {
      const wrapper = await mountTab(role, [pendidikanRow(1, { status: 0 }), pendidikanRow(2, { status: 1 })], { can_process: true })
      const menunggu = disabled(await rowMenuActions(wrapper, 'riwayat-actions-1'))
      expect(menunggu, `role ${role}`).toMatchObject({ edit: true, lampiran: false, anak: false })
      expect(menunggu.setujui).toBe(false)
      const disetujui = disabled(await rowMenuActions(wrapper, 'riwayat-actions-2'))
      expect(disetujui, `role ${role}`).toMatchObject({ edit: false, lampiran: false, anak: false })
      wrapper.unmount()
      document.body.innerHTML = ''
    }
  })

  it('admin pada baris Menunggu: dialog Lampiran dibuka MODE BACA (tanpa unggah/hapus); pemilik tetap bisa unggah', async () => {
    lampiranSvc.list.mockResolvedValue([{ id_attachment: 5, nama_berkas: 'ijazah.pdf', ukuran: 100, created_at: null } as never])
    const admin = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 0 })], { can_process: true })
    await selectRowAction(admin, 'riwayat-actions-1', 'lampiran')
    await flushPromises()
    expect(q('[data-testid="riwayat-lampiran-dialog"]')).not.toBeNull()
    expect(q('[data-testid="arsip-14-1"]')).not.toBeNull()
    expect(q('[data-testid="arsip-upload"]')).toBeNull()
    admin.unmount()
    document.body.innerHTML = ''

    const pemilik = await mountTab(Role.PEGAWAI, [pendidikanRow(1, { status: 0 })])
    await selectRowAction(pemilik, 'riwayat-actions-1', 'lampiran')
    await flushPromises()
    expect(q('[data-testid="arsip-upload"]')).not.toBeNull()
  })

  it('admin pada keluarga Menunggu: dialog Anak mode baca (tanpa Tambah Anak); pemilik boleh tambah', async () => {
    anakSvc.list.mockResolvedValue([])
    const cfg = { ...keluargaCfg }
    useAuthStore().setSession(akun(Role.SUPER_ADMIN))
    riwayat.list.mockResolvedValue([{ id_riwayat_keluarga: 5, status: 0, nama_pasangan: 'Pasangan', urutan_perkawinan: 1 }])
    const admin = mount(RiwayatTabHost, { props: { nip: NIP, descriptor: descriptor(cfg.jenis, cfg.title, { can_process: true }), config: cfg }, attachTo: document.body })
    await flushPromises()
    await selectRowAction(admin, 'riwayat-actions-5', 'anak')
    await flushPromises()
    expect(q('[data-testid="keluarga-anak-dialog"]')).not.toBeNull()
    expect(q('[data-testid="anak-add"]')).toBeNull()
    admin.unmount()
    document.body.innerHTML = ''

    useAuthStore().setSession(akun(Role.PEGAWAI))
    const pemilik = mount(RiwayatTabHost, { props: { nip: NIP, descriptor: descriptor(cfg.jenis, cfg.title), config: cfg }, attachTo: document.body })
    await flushPromises()
    await selectRowAction(pemilik, 'riwayat-actions-5', 'anak')
    await flushPromises()
    expect(q('[data-testid="anak-add"]')).not.toBeNull()
  })

  it('alur Admin (KP/Jabatan/…): baris status 0 TIDAK dikunci (BE tidak mengunci); alur self-service dikunci', async () => {
    const admin = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 0 })], { can_process: true, alur: 'admin' })
    expect(disabled(await rowMenuActions(admin, 'riwayat-actions-1'))).toMatchObject({ edit: false, lampiran: false, anak: false })
    admin.unmount()
    document.body.innerHTML = ''
    const self = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 0 })], { can_process: true, alur: 'self-service' })
    expect(disabled(await rowMenuActions(self, 'riwayat-actions-1'))).toMatchObject({ edit: true })
  })

  it('pemilik (role 2/6/7): Edit terkunci pada baris Menunggu, tetapi Lampiran dan Anak tetap aktif (S-2); Hapus (tarik) aktif', async () => {
    for (const role of [Role.PEGAWAI, Role.PTT, Role.PPPK]) {
      const wrapper = await mountTab(role, [pendidikanRow(1, { status: 0 })])
      const acts = disabled(await rowMenuActions(wrapper, 'riwayat-actions-1'))
      expect(acts, `role ${role}`).toMatchObject({ edit: true, lampiran: false, anak: false, hapus: false })
      wrapper.unmount()
      document.body.innerHTML = ''
    }
  })

  it('proses mengirim versi (updated_at baris); 409 → toast berpesan server + daftar dimuat ulang', async () => {
    riwayat.process.mockRejectedValue({ ...apiError(409), message: 'Pengajuan ini sudah diproses atau tidak lagi berlaku.' })
    const wrapper = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 0, updated_at: '2026-12-07 08:00:00' })], { can_process: true })
    await selectRowAction(wrapper, 'riwayat-actions-1', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()

    await vi.waitFor(() => expect(riwayat.process).toHaveBeenCalledWith(NIP, 'pendidikan', '1', expect.objectContaining({ aksi: 'setujui', versi: '2026-12-07 08:00:00' })))
    await vi.waitFor(() => expect(riwayat.list).toHaveBeenCalledTimes(2))
    expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan ini sudah diproses atau tidak lagi berlaku.')
  })

  it('404 (baris ditarik pemilik) saat proses → toast + daftar dimuat ulang', async () => {
    riwayat.process.mockRejectedValue({ ...apiError(404), message: 'Data tidak ditemukan.' })
    const wrapper = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 0 })], { can_process: true })
    await selectRowAction(wrapper, 'riwayat-actions-1', 'tolak')
    await flushPromises()
    const alasan = q<HTMLTextAreaElement>('[data-testid="approval-reason"] textarea, textarea')
    if (alasan) {
      alasan.value = 'Tidak lengkap'
      alasan.dispatchEvent(new Event('input'))
      await flushPromises()
    }
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(riwayat.list).toHaveBeenCalledTimes(2))
    expect(useToast().items.value.map((t) => t.message)).toContain('Data tidak ditemukan.')
  })

  it('422 data_sedang_ditinjau saat simpan (errors.status) → pesan server tampil di form', async () => {
    riwayat.update.mockRejectedValue(apiError(422, { status: ['Data ini sedang ditinjau admin. Tunggu hingga disetujui atau ditolak.'] }))
    const wrapper = await mountTab(Role.SUPER_ADMIN, [pendidikanRow(1, { status: 1 })])
    await selectRowAction(wrapper, 'riwayat-actions-1', 'edit')
    await flushPromises()
    q('[data-testid="riwayat-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    await vi.waitFor(() => expect(document.body.textContent).toContain('Data ini sedang ditinjau admin.'))
  })
})
