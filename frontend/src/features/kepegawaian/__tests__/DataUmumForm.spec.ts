/**
 * DataUmumForm (B-03, MAKE-010): isian per role ikut form legacy (nama/gelar/tgl lahir/jenis status hanya Super Admin;
 * jenis pegawai role 1/3), nilai awal dari detail (kerabat bebas → "Kerabat Lain"), kirim `PUT pegawai/{nip}/biodata`
 * (dengan foto → berkas), galat 422 per kolom + `errors.foto`, foto wajib bila pegawai belum punya foto.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/pegawai.service', () => ({ pegawaiService: { updateBiodata: vi.fn() } }))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))

import { Role, type RoleCode } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import DataUmumForm from '../components/DataUmumForm.vue'
import { pegawaiService } from '../services/pegawai.service'
import type { PegawaiDetail } from '../types'

import { apiError, NIP, pegawaiDetail } from './fixtures'

const update = vi.mocked(pegawaiService.updateBiodata)

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const field = (name: string) =>
  q<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(
    `[data-field="${name}"] select, [data-field="${name}"] input, [data-field="${name}"] textarea, select[data-field="${name}"], input[data-field="${name}"]`,
  )

async function mountForm(role: RoleCode, detail: PegawaiDetail) {
  loginAs(role)
  const wrapper = mount(DataUmumForm, { props: { detail }, global: { plugins: [createShellRouter()] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

async function setInput(name: string, value: string): Promise<void> {
  const el = field(name)
  if (!el) throw new Error(`isian ${name} tidak ada`)
  el.value = value
  el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input'))
  await flushPromises()
}

async function submit(): Promise<void> {
  // Validasi VeeValidate asinkron: pemanggil memakai vi.waitFor untuk hasilnya (CI lebih lambat dari lokal).
  q('[data-testid="data-umum-form"] form')?.dispatchEvent(new Event('submit'))
  await flushPromises()
  await new Promise((r) => setTimeout(r, 0))
  await flushPromises()
}

/** CR-239 (P-15): simpan langsung Super Admin dikonfirmasi dulu lewat dialog "Simpan perubahan data?" (teks usulan). */
async function yaSimpan(): Promise<void> {
  await vi.waitFor(() => expect(document.body.querySelector('[role="alertdialog"]')?.textContent ?? '').toContain('Simpan perubahan data?'))
  const ya = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.includes('Ya, simpan'))
  if (!ya) throw new Error('tombol Ya, simpan tidak ada')
  ya.click()
  await flushPromises()
}

/** CR-230 (P-15): jalur pengajuan dikonfirmasi dulu lewat dialog "Ajukan perubahan data?". */
async function yaAjukan(): Promise<void> {
  await vi.waitFor(() => expect(document.body.querySelector('[role="alertdialog"]')?.textContent ?? '').toContain('Ajukan perubahan data?'))
  const ya = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.includes('Ya, ajukan'))
  if (!ya) throw new Error('tombol Ya, ajukan tidak ada')
  ya.click()
  await flushPromises()
}

const lengkap = (extra: Parameters<typeof pegawaiDetail>[2] = {}) =>
  pegawaiDetail([], { npwp: '11', bpjs_kes: '22', no_taspen: '33', jenis_kerabat: 'Sepupu Jauh', no_telp_kerabat: '44', ada_foto: true }, extra)

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  update.mockReset()
  update.mockResolvedValue({ jalur: 'langsung', pegawai: lengkap(), pengajuan: null })
})

describe('DataUmumForm — isian per role', () => {
  it('CR-407: pegawai tanpa akun login → tanpa isian email, dengan keterangan', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap({ punya_akun: false }))
    expect(q('[data-field="email"]')).toBeNull()
    expect(q('[data-testid="data-umum-tanpa-akun"]')?.textContent).toContain('tidak punya akun login')
  })

  it('Super Admin: nama, gelar, tanggal lahir, jenis pegawai, jenis status, TMT status tersedia', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    for (const name of ['nama', 'glr_awal', 'glr_akhir', 'tgl_lahir', 'id_jenis_pegawai', 'id_jenis_status', 'tmt_status', 'email']) {
      expect(q(`[data-field="${name}"]`), name).not.toBeNull()
    }
    expect(q('[data-testid="data-umum-save"]')?.textContent).toContain('Simpan')
  })

  it('Pegawai: nama/gelar/tgl lahir READONLY (form legacy); tanpa jenis pegawai/jenis status; tombol "Ajukan Perubahan"', async () => {
    await mountForm(Role.PEGAWAI, lengkap({ aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    const ro = q('[data-testid="data-umum-readonly"]')
    for (const name of ['nama', 'glr_awal', 'glr_akhir', 'tgl_lahir']) {
      const input = ro?.querySelector<HTMLInputElement>(`[data-field="${name}"] input, input[data-field="${name}"]`)
      expect(input?.readOnly, name).toBe(true)
      expect(q(`[data-testid="data-umum-form"] form [data-field="${name}"]`), `${name} tidak di form kirim`).toBeNull()
    }
    expect((ro?.querySelector<HTMLInputElement>('[data-field="nama"] input, input[data-field="nama"]'))?.value).toBe('Budi Contoh')
    for (const name of ['id_jenis_pegawai', 'id_jenis_status', 'tmt_status']) {
      expect(q(`[data-field="${name}"]`), name).toBeNull()
    }
    expect(q('[data-field="npwp"]')).not.toBeNull()
    expect(q('[data-testid="data-umum-save"]')?.textContent).toContain('Ajukan Perubahan')
    expect(q('[data-testid="data-umum-form"]')?.textContent).toContain('berlaku setelah disetujui admin')
  })

  it('Admin Satker: jenis pegawai ada, nama hanya readonly', async () => {
    await mountForm(Role.ADMIN_SATKER, lengkap({ aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    expect(q('[data-field="id_jenis_pegawai"]')).not.toBeNull()
    expect(q('[data-testid="data-umum-form"] form [data-field="nama"]')).toBeNull()
    expect(q('[data-testid="data-umum-readonly"] [data-field="nama"]')).not.toBeNull()
  })

  it('Super Admin tanpa isian readonly terpisah (nama dapat diubah)', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    expect(q('[data-testid="data-umum-readonly"]')).toBeNull()
  })
})

describe('DataUmumForm — kirim', () => {
  it('nilai awal dari detail; kerabat bebas data lama → Kerabat Lain + teks; kirim PUT tanpa foto', async () => {
    const wrapper = await mountForm(Role.PEGAWAI, lengkap({ aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    expect((field('jenis_kerabat_lain') as HTMLInputElement).value).toBe('Sepupu Jauh')
    await setInput('no_hp', '0812-9999')
    await submit()
    expect(update).not.toHaveBeenCalled()
    await yaAjukan()

    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
    const [nip, payload, foto] = update.mock.calls[0]
    expect(nip).toBe(NIP)
    expect(payload).toMatchObject({ no_hp: '0812-9999', jenis_kerabat: 'Kerabat Lain', jenis_kerabat_lain: 'Sepupu Jauh', email: 'budi@contoh.test' })
    expect(payload).not.toHaveProperty('nama')
    expect(foto).toBeNull()
    await vi.waitFor(() => expect(wrapper.emitted('saved')).toHaveLength(1))
  })

  it('422 per kolom ditampilkan di isian; errors.foto di isian foto; tidak emit saved', async () => {
    update.mockRejectedValue(apiError(422, { npwp: ['Wajib diisi (angka).'], foto: ['Foto pegawai wajib diunggah.'] }))
    const wrapper = await mountForm(Role.SUPER_ADMIN, lengkap())
    await submit()
    await yaSimpan()

    await vi.waitFor(() => expect(q('[data-field="npwp"]')?.textContent ?? '').toContain('Wajib diisi (angka).'))
    expect(q('[data-testid="data-umum-berkas-error-0"]')?.textContent).toContain('Foto pegawai wajib diunggah.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('CR-228/CR-239: Super Admin melihat peringatan kunci + penanda "Sedang diajukan pegawai"; menyimpan langsung sesudah konfirmasi (bukan dialog tolak)', async () => {
    const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
    await mountForm(Role.SUPER_ADMIN, lengkap({ pengajuan: menunggu, kolom_terkunci: ['npwp'] }))
    expect(q('[data-testid="data-umum-peringatan-pengajuan"]')?.textContent?.trim()).toBe('Pegawai ini punya pengajuan yang menunggu verifikasi. Isian yang sedang diajukan dikunci; isian lain tersimpan langsung.')
    expect(q('[data-testid="data-umum-penanda-npwp"]')?.textContent?.trim()).toBe('Sedang diajukan pegawai')

    await submit()
    expect(document.body.textContent).not.toContain('Tolak pengajuan pegawai?')
    await yaSimpan()
    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
  })

  it('CR-228: pengaju dengan pengajuan menunggu → dialog konfirmasi TANPA peringatan "akan diganti" (aturan lama dihapus)', async () => {
    const menunggu = { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null }
    await mountForm(Role.PEGAWAI, lengkap({ pengajuan: menunggu, kolom_terkunci: ['npwp'], aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    expect(q('[data-testid="data-umum-penanda-npwp"]')?.textContent?.trim()).toBe('Sedang ditinjau admin')
    expect(q('[data-testid="data-umum-peringatan-pengajuan"]')).toBeNull()

    await submit()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')?.textContent ?? '').toContain('Ajukan perubahan data?'))
    expect(q('[data-testid="data-umum-pengajuan-diganti"]')).toBeNull()
    expect(q('[role="alertdialog"]')?.textContent).not.toContain('akan diganti')
    expect(update).not.toHaveBeenCalled()
    await yaAjukan()
    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
  })

  it('CR-230 (P-15): pengajuan tanpa pengajuan menunggu → dialog tanpa peringatan; "Batal" tidak mengirim', async () => {
    await mountForm(Role.PEGAWAI, lengkap({ aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    await submit()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')?.textContent ?? '').toContain('Ajukan perubahan data?'))
    expect(q('[data-testid="data-umum-pengajuan-diganti"]')).toBeNull()
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.trim() === 'Batal')?.click()
    await flushPromises()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')).toBeNull())
    expect(update).not.toHaveBeenCalled()
  })

  it('CR-239 (P-15): Super Admin (jalur langsung) selalu dikonfirmasi — Batal tidak menyimpan, "Ya, simpan" menyimpan', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    await submit()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')?.textContent ?? '').toContain('Simpan perubahan data?'))
    expect(q('[role="alertdialog"]')?.textContent).toContain('Perubahan langsung tersimpan ke data pegawai.')
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.trim() === 'Batal')?.click()
    await flushPromises()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')).toBeNull())
    await new Promise((r) => setTimeout(r, 0))
    expect(update).not.toHaveBeenCalled()

    await submit()
    await yaSimpan()
    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
  })

  it('CR-230: isian V5 — Jenis Kelamin & Status Pernikahan berupa radio (nilai tetap 1/2); foto = dropzone', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    for (const name of ['jenis_kelamin', 'status_pernikahan']) {
      const radios = document.body.querySelectorAll<HTMLInputElement>(`[data-field="${name}"] input[type="radio"]`)
      expect([...radios].map((r) => r.value), name).toEqual(['1', '2'])
      expect(q(`[data-field="${name}"] [role="combobox"]`), name).toBeNull()
    }
    expect(q('[data-testid="data-umum-berkas-0"] [data-testid="file-dropzone"]')?.getAttribute('data-appearance')).toBe('dropzone')
  })

  it('CR-230: 422 → banner berjudul "Periksa kembali isian Anda" + jumlah isian; jaringan → "Tidak dapat terhubung ke server"', async () => {
    update.mockRejectedValueOnce(apiError(422, { npwp: ['Wajib diisi (angka).'], nik: ['Wajib diisi.'] }))
    await mountForm(Role.SUPER_ADMIN, lengkap())
    await submit()
    await yaSimpan()
    await vi.waitFor(() => expect(q('[data-testid="data-umum-general-error"]')?.textContent ?? '').toContain('Periksa kembali isian Anda'))
    expect(q('[data-testid="data-umum-jumlah-galat"]')?.textContent).toContain('Ada 2 isian yang belum valid.')
    expect(q('[data-testid="data-umum-general-error"]')?.getAttribute('role')).toBe('alert')

    update.mockRejectedValueOnce(apiError(null))
    await submit()
    await yaSimpan()
    await vi.waitFor(() => expect(q('[data-testid="data-umum-general-error"]')?.textContent ?? '').toContain('Tidak dapat terhubung ke server'))
    expect(q('[data-testid="data-umum-jumlah-galat"]')).toBeNull()
  })

  it('foto wajib dipilih bila pegawai belum punya foto (legacy)', async () => {
    await mountForm(Role.SUPER_ADMIN, pegawaiDetail([], { npwp: '1', bpjs_kes: '2', no_taspen: '3', jenis_kerabat: 'Anak', no_telp_kerabat: '4', ada_foto: false }))
    await submit()

    await vi.waitFor(() => expect(q('[data-testid="data-umum-berkas-error-0"]')?.textContent ?? '').toContain('wajib diunggah'))
    expect(update).not.toHaveBeenCalled()
  })
})

describe('DataUmumForm — catatan review CR-230 (CR-231)', () => {
  it('radio V5 → payload: memilih opsi lain mengirim kodenya (1/2) apa adanya', async () => {
    await mountForm(Role.SUPER_ADMIN, lengkap())
    const radios = [...document.body.querySelectorAll<HTMLInputElement>('[data-field="jenis_kelamin"] input[type="radio"]')]
    const lain = radios.find((r) => !r.checked)!
    lain.checked = true
    lain.dispatchEvent(new Event('change'))
    await flushPromises()
    await submit()
    await yaSimpan()
    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
    expect(update.mock.calls[0][1]).toMatchObject({ jenis_kelamin: lain.value })
  })

  it('pengajuan: 422 sesudah "Ya, ajukan" → galat di isian + banner, tidak emit saved', async () => {
    update.mockRejectedValueOnce(apiError(422, { no_hp: ['Nomor HP tidak valid.'] }))
    const wrapper = await mountForm(Role.PEGAWAI, lengkap({ aksi: { ubah_biodata: true, ubah_langsung: false, koreksi_nip: false, proses_biodata: false } }))
    await submit()
    await yaAjukan()
    await vi.waitFor(() => expect(update).toHaveBeenCalledTimes(1))
    await vi.waitFor(() => expect(q('[data-field="no_hp"]')?.textContent ?? '').toContain('Nomor HP tidak valid.'))
    expect(q('[data-testid="data-umum-general-error"]')?.textContent).toContain('Periksa kembali isian Anda')
    expect(q('[role="alertdialog"]')).toBeNull()
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
