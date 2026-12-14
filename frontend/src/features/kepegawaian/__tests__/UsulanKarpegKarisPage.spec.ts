/**
 * Halaman Usulan Karpeg/Karis (B-17, MAKE-007) — mode halaman usulan mandiri: pengusul (role 2) melihat usulan sendiri
 * (GET usulan/{jenis}/saya), mengajukan dengan berkas kolom `berkas[file_*]`, Edit/Hapus nonaktif untuk baris
 * Disetujui; role 1 melihat antrean (GET usulan/{jenis}) dengan filter status dan Setujui/Tolak; role 4 tanpa proses;
 * unduh berkas kolom; Karis/Karsu: judul menurut jenis kelamin dan syarat keluarga.
 */
import { DOMWrapper, enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../riwayat/usulan.service', () => ({ usulanService: { saya: vi.fn(), antrean: vi.fn(), tandaTerima: vi.fn() } }))
vi.mock('../riwayat/riwayat.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../riwayat/riwayat.service')>()
  return { ...actual, riwayatService: { tabs: vi.fn(), list: vi.fn(), create: vi.fn(), update: vi.fn(), remove: vi.fn(), process: vi.fn(), unduhKolomBerkas: vi.fn() } }
})

import { Role, type RoleCode } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import { riwayatService } from '../riwayat/riwayat.service'
import { usulanService } from '../riwayat/usulan.service'
import UsulanKarpegKarisPage from '../views/UsulanKarpegKarisPage.vue'

import { apiError, NIP } from './fixtures'

const usulan = vi.mocked(usulanService)
const riwayat = vi.mocked(riwayatService)

const baris = (id: number, status: number, extra: Record<string, unknown> = {}) => ({
  id_riwayat_karpeg: id,
  id_riwayat_kariskarsu: id,
  nip: NIP,
  jenis_permohonan: 'Permohonan Pertama',
  file_1: { ada: true, format: 'pdf' },
  file_2: { ada: true, format: 'pdf' },
  file_3: { ada: true, format: 'pdf' },
  file_4: { ada: true, format: 'pdf' },
  file_5: { ada: true, format: 'pdf' },
  file_surat_hilang: { ada: false, format: null },
  status,
  reason_note: status === 2 ? 'Foto buram' : null,
  created_at: '2026-10-01 03:00:00',
  ...extra,
})

const saya = (extra: Record<string, unknown> = {}) => ({
  pegawai: { nip: NIP, nama: 'Budi', glr_awal: null, glr_akhir: null, jenis_kelamin: 1 },
  can_create: true,
  can_edit: true,
  can_delete: true,
  syarat_terpenuhi: true,
  items: [baris(1, 1), baris(2, 0)],
  ...extra,
})

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const toastTeks = () => useToast().items.value.map((t) => `${t.title ?? ''}|${t.message}`)

beforeEach(() => {
  useToast().clear()
  for (const fn of [...Object.values(usulan), ...Object.values(riwayat)]) fn.mockReset()
  usulan.saya.mockResolvedValue(saya())
  usulan.antrean.mockResolvedValue({ can_process: true, items: [baris(2, 0, { nama: 'Budi', satker: 'Biro SDM' })] })
})

async function mountPage(role: RoleCode, query = '') {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/karpeg-karis', name: 'karpeg-karis-usulan', component: UsulanKarpegKarisPage })
  await router.push(`/karpeg-karis${query}`)
  await router.isReady()
  const wrapper = mount(UsulanKarpegKarisPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

const body = () => new DOMWrapper(document.body)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

/** CR-233 (P-15): pengusul mengonfirmasi dulu lewat dialog "Ajukan usulan …?" / "Ajukan perubahan data?". */
async function klikKonfirmasi(label: 'Ya, ajukan' | 'Batal' = 'Ya, ajukan'): Promise<void> {
  await vi.waitFor(() => expect(q('[role="alertdialog"]')).not.toBeNull())
  ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].find((b) => b.textContent?.trim() === label)?.click()
  await flushPromises()
}

async function isiLengkap(): Promise<void> {
  q<HTMLButtonElement>('[data-testid="usulan-add"]')?.click()
  await flushPromises()
  const select = q<HTMLSelectElement>('[data-field="jenis_permohonan"] select')!
  select.value = 'Permohonan Pertama'
  select.dispatchEvent(new Event('change'))
  for (const kolom of ['file_1', 'file_2', 'file_3', 'file_4', 'file_5']) {
    const input = q<HTMLInputElement>(`[data-testid="usulan-berkas-${kolom}"] input[type="file"]`)!
    Object.defineProperty(input, 'files', { value: [new File(['%PDF'], `${kolom}.pdf`, { type: 'application/pdf' })], configurable: true })
    input.dispatchEvent(new Event('change'))
  }
  await flushPromises()
  q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
  await flushPromises()
}

describe('Usulan Karpeg/Karis — pengusul (role 2)', () => {
  it('memuat usulan saya; Edit/Hapus nonaktif untuk baris Disetujui; label ⋮ & testid', async () => {
    await mountPage(Role.PEGAWAI)
    expect(usulan.saya).toHaveBeenCalledWith('karpeg')
    expect(usulan.antrean).not.toHaveBeenCalled()
    const disetujui = await rowMenuActions(body(), 'usulan-actions-1')
    expect(disetujui.map((i) => [i.key, i.disabled])).toEqual([['edit', true], ['berkas', false], ['tanda-terima', false], ['hapus', true]])
    const menunggu = await rowMenuActions(body(), 'usulan-actions-2')
    expect(menunggu.map((i) => i.disabled)).toEqual([false, false, false])
    expect(q('[data-testid="usulan-actions-2"]')?.getAttribute('aria-label')).toContain('Aksi untuk Kartu Pegawai')
    expect(q('[data-testid="usulan-actions-2"]')?.closest('td')?.classList.contains('sticky')).toBe(true)
  })

  it('aditif WS-2 MAKE-013: ⋮ "Unduh tanda terima" (hanya Disetujui) → PDF usulan/{jenis}/{id}/tanda-terima', async () => {
    let selesai: (v: { blob: Blob; nama: string }) => void = () => undefined
    usulan.tandaTerima.mockImplementation(() => new Promise((ok) => (selesai = ok)))
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:tt'), revokeObjectURL: vi.fn() })
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    await mountPage(Role.PEGAWAI)

    expect((await rowMenuActions(body(), 'usulan-actions-2')).map((i) => i.key)).not.toContain('tanda-terima')
    await selectRowAction(body(), 'usulan-actions-1', 'tanda-terima')
    await flushPromises()
    // Selama unduh: item baris itu dinonaktifkan (review FE-4).
    expect((await rowMenuActions(body(), 'usulan-actions-1')).find((i) => i.key === 'tanda-terima')?.disabled).toBe(true)
    document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    selesai({ blob: new Blob(['%PDF'], { type: 'application/pdf' }), nama: 'tanda_terima_karpeg_1.pdf' })
    await flushPromises()

    expect(usulan.tandaTerima).toHaveBeenCalledWith('karpeg', '1')
    expect(klik).toHaveBeenCalled()
    klik.mockRestore()
  })

  it('ajukan: berkas wajib dicek; kirim create(nip, karpeg, fields, values, { file_1..5 }) dengan kunci kolom', async () => {
    riwayat.create.mockResolvedValue({})
    await mountPage(Role.PEGAWAI)
    q<HTMLButtonElement>('[data-testid="usulan-add"]')?.click()
    await flushPromises()

    const select = q<HTMLSelectElement>('[data-field="jenis_permohonan"] select')!
    select.value = 'Permohonan Pertama'
    select.dispatchEvent(new Event('change'))
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(q('[data-testid="usulan-berkas-error-file_1"]')?.textContent).toContain('SK CPNS wajib diunggah.')
    expect(q('[data-testid="usulan-berkas-error-file_surat_hilang"]')).toBeNull()
    expect(riwayat.create).not.toHaveBeenCalled()

    const files: Record<string, File> = {}
    for (const kolom of ['file_1', 'file_2', 'file_3', 'file_4', 'file_5']) {
      files[kolom] = new File(['%PDF'], `${kolom}.pdf`, { type: 'application/pdf' })
      const input = q<HTMLInputElement>(`[data-testid="usulan-berkas-${kolom}"] input[type="file"]`)!
      Object.defineProperty(input, 'files', { value: [files[kolom]], configurable: true })
      input.dispatchEvent(new Event('change'))
    }
    await flushPromises()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(riwayat.create).not.toHaveBeenCalled()
    await klikKonfirmasi()

    expect(riwayat.create).toHaveBeenCalledTimes(1)
    const [nip, jenis, , values, berkas] = riwayat.create.mock.calls[0]!
    expect([nip, jenis, values]).toEqual([NIP, 'karpeg', { jenis_permohonan: 'Permohonan Pertama' }])
    expect(berkas).toEqual(files)
    expect(usulan.saya).toHaveBeenCalledTimes(2)
  })

  it('berkas bersyarat yang syaratnya tidak terpenuhi tidak dikirim (surat hilang untuk permohonan pertama)', async () => {
    riwayat.create.mockResolvedValue({})
    await mountPage(Role.PEGAWAI)
    q<HTMLButtonElement>('[data-testid="usulan-add"]')?.click()
    await flushPromises()
    const select = q<HTMLSelectElement>('[data-field="jenis_permohonan"] select')!
    select.value = 'Permohonan Pertama'
    select.dispatchEvent(new Event('change'))
    for (const kolom of ['file_1', 'file_2', 'file_3', 'file_4', 'file_5', 'file_surat_hilang']) {
      const input = q<HTMLInputElement>(`[data-testid="usulan-berkas-${kolom}"] input[type="file"]`)!
      Object.defineProperty(input, 'files', { value: [new File(['%PDF'], `${kolom}.pdf`, { type: 'application/pdf' })], configurable: true })
      input.dispatchEvent(new Event('change'))
    }
    await flushPromises()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await klikKonfirmasi()
    expect(Object.keys(riwayat.create.mock.calls[0]![4] ?? {}).sort()).toEqual(['file_1', 'file_2', 'file_3', 'file_4', 'file_5'])
  })

  it('hapus (pengusul): NIP dari identitas usulan/saya', async () => {
    usulan.saya.mockResolvedValue(saya({ items: [baris(2, 0, { nip: 'NIP-BARIS-LAIN' })] }))
    riwayat.remove.mockResolvedValue()
    await mountPage(Role.PEGAWAI)
    await selectRowAction(body(), 'usulan-actions-2', 'hapus')
    ;[...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Ya, hapus')?.click()
    await flushPromises()
    expect(riwayat.remove).toHaveBeenCalledWith(NIP, 'karpeg', '2')
    expect(toastTeks()).toContain('|Usulan dihapus.')
  })

  it('Karis/Karsu: judul menurut jenis kelamin; tanpa riwayat keluarga → Ajukan nonaktif + keterangan', async () => {
    usulan.saya.mockResolvedValue(saya({ syarat_terpenuhi: false, items: [] }))
    await mountPage(Role.PEGAWAI, '?jenis=kariskarsu')
    expect(usulan.saya).toHaveBeenCalledWith('kariskarsu')
    expect(q('[data-testid="usulan-kariskarsu"]')?.textContent).toContain('Usulan Kartu Istri (Karis)')
    expect(q<HTMLButtonElement>('[data-testid="usulan-add"]')?.disabled).toBe(true)
    expect(q('[data-testid="usulan-syarat"]')).not.toBeNull()
  })

  it('berkas: dialog daftar kolom; Unduh memanggil GET …/berkas/{kolom}', async () => {
    riwayat.unduhKolomBerkas.mockResolvedValue(new Blob(['x']))
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:x')
    globalThis.URL.revokeObjectURL = vi.fn()
    await mountPage(Role.PEGAWAI)
    await selectRowAction(body(), 'usulan-actions-1', 'berkas')
    expect(q('[data-testid="berkas-unduh-file_surat_hilang"]')).toBeNull()
    q<HTMLButtonElement>('[data-testid="berkas-unduh-file_1"]')?.click()
    await flushPromises()
    expect(riwayat.unduhKolomBerkas).toHaveBeenCalledWith(NIP, 'karpeg', '1', 'file_1')
  })
})

describe('Usulan Karpeg/Karis — antrean', () => {
  it('role 1: antrean + filter status; Setujui → process', async () => {
    riwayat.process.mockResolvedValue({})
    await mountPage(Role.SUPER_ADMIN)
    expect(usulan.antrean).toHaveBeenCalledWith('karpeg', '')
    expect(q('[data-testid="usulan-row-2"]')?.textContent).toContain('Biro SDM')

    const filter = q<HTMLSelectElement>('[data-field="status"] select')!
    filter.value = '0'
    filter.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(usulan.antrean).toHaveBeenLastCalledWith('karpeg', '0')

    // AGENTS.md §1: Setujui/Tolak → Berkas.
    expect((await rowMenuActions(body(), 'usulan-actions-2')).map((i) => i.key)).toEqual(['setujui', 'tolak', 'berkas'])
    await selectRowAction(body(), 'usulan-actions-2', 'setujui')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
    expect(riwayat.process).toHaveBeenCalledWith(NIP, 'karpeg', '2', { aksi: 'setujui', reason_note: '', versi: null })
  })

  it('role 4: antrean tanpa Setujui/Tolak', async () => {
    usulan.antrean.mockResolvedValue({ can_process: false, items: [baris(2, 0, { nama: 'Budi' })] })
    await mountPage(Role.ADMIN_VIEW_ESELON1)
    expect((await rowMenuActions(body(), 'usulan-actions-2')).map((i) => i.key)).toEqual(['berkas'])
  })
})

describe('Usulan Karpeg/Karis — tampilan V5 (CR-233)', () => {
  it('kartu kaca berjudul + tab bergaris bawah; dialog form = UiFormDialog dengan dropzone', async () => {
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="usulan-karpeg-karis-page"]')?.textContent).toContain('Usulan Karpeg/Karis')
    q<HTMLButtonElement>('[data-testid="usulan-add"]')?.click()
    await flushPromises()
    expect(q('[data-testid="usulan-dialog"]')?.getAttribute('role')).toBe('dialog')
    expect(q('[data-testid="usulan-berkas-file_1"] [data-testid="file-dropzone"]')?.getAttribute('data-appearance')).toBe('dropzone')
    expect(q('[data-testid="usulan-save"]')?.getAttribute('form')).toBe('usulan-form')
  })

  it('P-15: Batal pada konfirmasi tidak mengirim; "Ya, ajukan" → create + toast "Pengajuan terkirim"', async () => {
    riwayat.create.mockResolvedValue({})
    await mountPage(Role.PEGAWAI)
    await isiLengkap()
    expect(q('[role="alertdialog"]')?.textContent).toContain('Ajukan usulan')
    await klikKonfirmasi('Batal')
    await vi.waitFor(() => expect(q('[role="alertdialog"]')).toBeNull())
    expect(riwayat.create).not.toHaveBeenCalled()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await klikKonfirmasi()
    expect(riwayat.create).toHaveBeenCalledTimes(1)
    expect(toastTeks().some((t) => t.startsWith('Pengajuan terkirim|') && t.endsWith('usulan tersimpan dan menunggu proses.'))).toBe(true)
  })

  it('edit pengusul → judul konfirmasi "Ajukan perubahan data?"', async () => {
    await mountPage(Role.PEGAWAI)
    await selectRowAction(body(), 'usulan-actions-2', 'edit')
    await flushPromises()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await vi.waitFor(() => expect(q('[role="alertdialog"]')?.textContent).toContain('Ajukan perubahan data?'))
  })

  it('422 sesudah "Ya, ajukan" → banner "Periksa kembali isian Anda" + jumlah isian; jaringan → "Tidak dapat terhubung ke server"', async () => {
    riwayat.create.mockRejectedValueOnce(apiError(422, { jenis_permohonan: ['Jenis permohonan tidak valid.'] }))
    await mountPage(Role.PEGAWAI)
    await isiLengkap()
    await klikKonfirmasi()
    await vi.waitFor(() => expect(q('[data-testid="usulan-general-error"]')?.textContent ?? '').toContain('Periksa kembali isian Anda'))
    expect(q('[data-testid="usulan-jumlah-galat"]')?.textContent).toContain('Ada 1 isian yang belum valid.')
    expect(q('[data-field="jenis_permohonan"]')?.textContent).toContain('Jenis permohonan tidak valid.')
    expect(q('[data-testid="usulan-dialog"]')).not.toBeNull()

    riwayat.create.mockRejectedValueOnce(apiError(null))
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await klikKonfirmasi()
    await vi.waitFor(() => expect(q('[data-testid="usulan-general-error"]')?.textContent ?? '').toContain('Tidak dapat terhubung ke server'))
    expect(toastTeks()).toEqual([])
  })

  it('memuat → kerangka tabel; kosong → State Message "Belum ada usulan"', async () => {
    let lepas: (v: unknown) => void = () => {}
    usulan.saya.mockReturnValue(new Promise((r) => (lepas = r)) as never)
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="usulan-loading"]')).not.toBeNull()
    lepas(saya({ items: [] }))
    await flushPromises()
    expect(q('[data-testid="usulan-loading"]')).toBeNull()
    expect(q('[data-testid="usulan-empty"]')?.textContent).toContain('Belum ada usulan')
  })

  it('galat 500 → "Coba lagi" memuat ulang + tautan Halo (role Halo); 403 tanpa Coba lagi', async () => {
    usulan.saya.mockRejectedValueOnce(apiError(500))
    const pertama = await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="usulan-failure"]')?.getAttribute('data-kind')).toBe('other')
    expect(q('[data-testid="usulan-halo"]')?.textContent).toContain('Hubungi Halo Simpeg')
    q<HTMLButtonElement>('[data-testid="usulan-retry"]')?.click()
    await flushPromises()
    expect(usulan.saya).toHaveBeenCalledTimes(2)
    expect(q('[data-testid="usulan-row-1"]')).not.toBeNull()

    pertama.unmount()
    usulan.antrean.mockRejectedValueOnce(apiError(403))
    await mountPage(Role.SUPER_ADMIN)
    expect(q('[data-testid="usulan-failure"]')).not.toBeNull()
    expect(q('[data-testid="usulan-retry"]')).toBeNull()
  })

  it('paginasi klien 10 baris per halaman; jumlah hasil diumumkan (sr-only aria-live)', async () => {
    usulan.antrean.mockResolvedValue({ can_process: true, items: Array.from({ length: 12 }, (_, i) => baris(i + 1, 0, { nama: `Pegawai ${i + 1}` })) })
    await mountPage(Role.SUPER_ADMIN)
    expect(document.body.querySelectorAll('[data-testid^="usulan-row-"]')).toHaveLength(10)
    const jumlah = q('[data-testid="usulan-jumlah"]')!
    expect(jumlah.getAttribute('aria-live')).toBe('polite')
    expect(jumlah.textContent).toBe('12 data')
    q<HTMLButtonElement>('[aria-label="Halaman berikutnya"]')!.click()
    await flushPromises()
    expect([...document.body.querySelectorAll('[data-testid^="usulan-row-"]')].map((r) => r.getAttribute('data-testid'))).toEqual(['usulan-row-11', 'usulan-row-12'])
  })

  it('antrean: Setujui → toast "Usulan disetujui."', async () => {
    riwayat.process.mockResolvedValue({})
    await mountPage(Role.SUPER_ADMIN)
    await selectRowAction(body(), 'usulan-actions-2', 'setujui')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
    expect(toastTeks()).toContain('|Usulan disetujui.')
  })

  it('R1: aksi ⋮ pada baris di halaman 2 bekerja pada baris yang benar', async () => {
    riwayat.process.mockResolvedValue({})
    usulan.antrean.mockResolvedValue({ can_process: true, items: Array.from({ length: 12 }, (_, i) => baris(i + 1, 0, { nama: `Pegawai ${i + 1}` })) })
    await mountPage(Role.SUPER_ADMIN)
    q<HTMLButtonElement>('[aria-label="Halaman berikutnya"]')!.click()
    await flushPromises()
    await selectRowAction(body(), 'usulan-actions-12', 'setujui')
    expect(q('[role="dialog"], [role="alertdialog"]')?.textContent).toContain('Pegawai 12')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
    expect(riwayat.process).toHaveBeenCalledWith(NIP, 'karpeg', '12', { aksi: 'setujui', reason_note: '', versi: null })
  })

  it('R1: hapus satu-satunya baris di halaman 2 → halaman dijepit kembali ke halaman 1', async () => {
    const sebelas = Array.from({ length: 11 }, (_, i) => baris(i + 1, 0))
    usulan.saya.mockResolvedValueOnce(saya({ items: sebelas })).mockResolvedValueOnce(saya({ items: sebelas.slice(0, 10) }))
    riwayat.remove.mockResolvedValue()
    await mountPage(Role.PEGAWAI)
    q<HTMLButtonElement>('[aria-label="Halaman berikutnya"]')!.click()
    await flushPromises()
    expect([...document.body.querySelectorAll('[data-testid^="usulan-row-"]')].map((r) => r.getAttribute('data-testid'))).toEqual(['usulan-row-11'])
    await selectRowAction(body(), 'usulan-actions-11', 'hapus')
    ;[...document.body.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Ya, hapus')?.click()
    await flushPromises()
    expect(riwayat.remove).toHaveBeenCalledWith(NIP, 'karpeg', '11')
    expect(document.body.querySelectorAll('[data-testid^="usulan-row-"]')).toHaveLength(10)
    expect(q('[data-testid="usulan-row-1"]')).not.toBeNull()
    expect(q('[data-ui="pagination-nav"] [aria-current="page"]')?.textContent?.trim()).toBe('1')
  })

  it('R1: edit → "Ajukan perubahan data?" → "Ya, ajukan" → update(nip, jenis, id, fields, values, berkas)', async () => {
    riwayat.update.mockResolvedValue({})
    await mountPage(Role.PEGAWAI)
    await selectRowAction(body(), 'usulan-actions-2', 'edit')
    await flushPromises()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(q('[role="alertdialog"]')?.textContent).toContain('Ajukan perubahan data?')
    expect(riwayat.update).not.toHaveBeenCalled()
    await klikKonfirmasi()
    expect(riwayat.update).toHaveBeenCalledTimes(1)
    const [nip, jenis, id, , values, berkas] = riwayat.update.mock.calls[0]!
    expect([nip, jenis, id]).toEqual([NIP, 'karpeg', '2'])
    expect(values).toEqual({ jenis_permohonan: 'Permohonan Pertama' })
    expect(berkas).toEqual({})
    expect(toastTeks().some((t) => t.startsWith('Pengajuan terkirim|'))).toBe(true)
  })
})

describe('Usulan Karpeg/Karis — kunci pengajuan (CR-236)', () => {
  const VERSI = '2026-12-08 02:00:00'

  async function setujuiBaris2(): Promise<void> {
    await selectRowAction(body(), 'usulan-actions-2', 'setujui')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
  }

  it('putusan (b) ikut legacy: Edit pemilik tetap aktif pada baris Menunggu, nonaktif pada Disetujui', async () => {
    await mountPage(Role.PEGAWAI)
    const menunggu = await rowMenuActions(body(), 'usulan-actions-2')
    expect(menunggu.find((i) => i.key === 'edit')?.disabled).toBe(false)
    expect(menunggu.find((i) => i.key === 'hapus')?.disabled).toBe(false)
    expect((await rowMenuActions(body(), 'usulan-actions-1')).find((i) => i.key === 'edit')?.disabled).toBe(true)
  })

  it('proses mengirim versi = updated_at baris yang dilihat', async () => {
    usulan.antrean.mockResolvedValue({ can_process: true, items: [baris(2, 0, { nama: 'Budi', updated_at: VERSI })] })
    riwayat.process.mockResolvedValue({})
    await mountPage(Role.SUPER_ADMIN)
    await setujuiBaris2()
    expect(riwayat.process).toHaveBeenCalledWith(NIP, 'karpeg', '2', { aksi: 'setujui', reason_note: '', versi: VERSI })
  })

  it.each([
    [409, 'Pengajuan berubah sejak dibuka; muat ulang.'],
    [404, 'Usulan Kartu Pegawai tidak ditemukan.'],
  ])('%i saat proses → dialog ditutup, toast pesan server, antrean dimuat ulang', async (status, pesan) => {
    usulan.antrean.mockResolvedValue({ can_process: true, items: [baris(2, 0, { nama: 'Budi', updated_at: VERSI })] })
    riwayat.process.mockRejectedValueOnce({ ...apiError(status), message: pesan })
    await mountPage(Role.SUPER_ADMIN)
    expect(usulan.antrean).toHaveBeenCalledTimes(1)
    await setujuiBaris2()
    await vi.waitFor(() => expect(toastTeks()).toContain(`|${pesan}`))
    expect(usulan.antrean).toHaveBeenCalledTimes(2)
    expect(q('[data-testid="approval-confirm"]')).toBeNull()
  })

  it('422 saat simpan edit → pesan server tampil di form, dialog tetap terbuka', async () => {
    const pesan = 'Data ini sedang ditinjau admin. Tunggu hingga disetujui atau ditolak.'
    riwayat.update.mockRejectedValueOnce(apiError(422, { status: [pesan] }))
    await mountPage(Role.PEGAWAI)
    await selectRowAction(body(), 'usulan-actions-2', 'edit')
    await flushPromises()
    q('[data-testid="usulan-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    await klikKonfirmasi()
    await vi.waitFor(() => expect(q('[data-testid="usulan-dialog"]')?.textContent ?? '').toContain(pesan))
    expect(toastTeks()).toEqual([])
  })
})

describe('Usulan Karpeg/Karis — pola gulir page-fill (CR-235)', () => {
  it('antrean (role 1/4/5): section page-fill → kartu kaca fill → kartu tabel fill → wadah table-fill', async () => {
    await mountPage(Role.SUPER_ADMIN)
    expect(q('[data-testid="usulan-karpeg-karis-section"]')?.classList.contains('page-fill')).toBe(true)
    const gulir = q('[data-testid="usulan-gulir"]')!
    expect(gulir.classList.contains('table-fill')).toBe(true)
    expect(gulir.querySelector('[data-testid="usulan-table"]')).not.toBeNull()
    // Rantai tinggi: setiap pembungkus antara page-fill dan table-fill adalah kolom flex yang boleh menyusut (min-h-0).
    expect(q('[data-testid="usulan-karpeg"]')?.className).toContain('min-h-0')
    expect(q('[data-testid="usulan-karpeg"]')?.parentElement?.className).toContain('min-h-0')
  })

  it('pengusul (role 2): daftar pendek tetap menggulir normal (tanpa page-fill/table-fill)', async () => {
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="usulan-karpeg-karis-section"]')?.classList.contains('page-fill')).toBe(false)
    expect(q('[data-testid="usulan-gulir"]')?.classList.contains('table-fill')).toBe(false)
  })
})

describe('Usulan Karpeg/Karis — filter status sejajar judul kartu (CR-268)', () => {
  it.each([
    ['', 'karpeg'],
    ['?jenis=kariskarsu', 'kariskarsu'],
  ])('antrean %s: filter di area actions kepala kartu, sejajar judul; tanpa baris filter terpisah; saring tetap', async (query, jenis) => {
    await mountPage(Role.SUPER_ADMIN, query)
    const filter = q('[data-testid="usulan-filter"]')!
    expect(filter).not.toBeNull()
    const kepala = filter.closest('header')!
    expect(kepala).not.toBeNull()
    expect(kepala.querySelector('h2')?.textContent).toContain('Antrean Usulan')
    expect(kepala.textContent).toContain('Usulan seluruh pegawai.')
    // satu-satunya isian status ada di kepala kartu (tidak ada baris filter di badan kartu)
    expect(document.body.querySelectorAll('[data-field="status"]')).toHaveLength(1)
    expect(q(`[data-testid="usulan-${jenis}"] header [data-field="status"]`)).not.toBeNull()
    // tabel langsung di bawah kepala kartu dengan garis pemisah, pola table-fill (CR-235) tetap
    const gulir = q('[data-testid="usulan-gulir"]')!
    expect(gulir.className).toContain('table-fill')
    expect(gulir.className).toContain('border-t')
    // aria-label tetap
    expect(filter.querySelector('[aria-label="Saring status"]')).not.toBeNull()

    const sel = q<HTMLSelectElement>('[data-field="status"] select')!
    sel.value = '2'
    sel.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(usulan.antrean).toHaveBeenLastCalledWith(jenis, '2')
  })

  it('mode Saya (pegawai): tanpa filter status; tombol Ajukan tetap di actions', async () => {
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="usulan-filter"]')).toBeNull()
    expect(q('[data-field="status"]')).toBeNull()
    expect(q('[data-testid="usulan-add"]')?.closest('header')).not.toBeNull()
  })
})
