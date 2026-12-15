/**
 * Paket 3 M7 (MAKE-026), diselaraskan F6-18 (keputusan Horii 03-11-2026) — Tanda tangani surat cuti: item ⋮ hanya bila
 * `aksi.esign` server (penanda tangan pemilik tugas; urutan AGENTS §1), dua langkah sesudah Setujui/Tangguhkan, dialog
 * passphrase bertipe password yang dikosongkan setelah kirim/tutup dan tidak bocor ke storage/URL, galat 422 per kolom
 * (`passphrase`/`nip`/`status`), sukses → muat ulang. Service dengan klien asli ada di cuti.service.amplop.spec.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { konfirmasiTutup, setujuTutupFormulir } from '@/shared/ui/__tests__/dialogTutup.helpers'

vi.mock('../services/cuti.service', () => ({
  cutiService: {
    list: vi.fn(),
    detail: vi.fn(),
    process: vi.fn(),
    tunda: vi.fn(),
    remove: vi.fn(),
    pengingat: vi.fn(),
    lampiran: vi.fn(),
    surat: vi.fn(),
    opsi: vi.fn(),
    hitungLama: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    esign: vi.fn(),
    esignStatus: vi.fn(),
  },
}))

import { Role } from '@/features/auth/types'
import type { ApiError } from '@/lib/axios'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import { namaPenandaAtasNama } from '../composables/useCutiAksi'
import EsignDialog from '../components/EsignDialog.vue'
import { cutiService } from '../services/cuti.service'
import type { CutiItem, CutiListResponse } from '../types'
import CutiPage from '../views/CutiPage.vue'

const svc = vi.mocked(cutiService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const PASS = 'rahasia-Passphrase-123'

const apiError = (status: number, errors: Record<string, string[]> | null = null): ApiError =>
  ({ status, message: `HTTP ${status}`, errors, isNetworkError: false, original: new Error('x') }) as ApiError

const AKSI = { ubah: false, hapus: false, proses: false, tangguhkan: false, tunda: false, esign: false, esign_atas_nama: false, unduh_surat: false, proses_atas_nama: false, tangguhkan_atas_nama: false }

const baris = (id: number, aksi: Partial<typeof AKSI> = {}): CutiItem =>
  ({
    id,
    nip: '198001012005011001',
    nama: 'Budi Santoso',
    nama_jenis_cuti: 'Cuti Tahunan',
    tgl_mulai: '2026-11-04',
    tgl_akhir: '2026-11-06',
    lama_cuti: 3,
    status: 1,
    nama_atasan_langsung: null,
    nama_yang_menyetujui: null,
    label_status: 'Disetujui',
    nada_status: 'success',
    tahap: [],
    aksi: { ...AKSI, ...aksi },
  }) as unknown as CutiItem

const daftar = (items: CutiItem[]): CutiListResponse => ({ items, total: items.length, page: 1, per_page: 20, mode: 'admin', can_create: false })

async function mountPage(role: number = Role.ADMIN_SATKER) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: CutiPage })
  router.addRoute({ path: '/layanan/cuti/:id', name: 'layanan-cuti-detail', component: { render: () => null } })
  await router.push('/layanan/cuti?tab=admin')
  await router.isReady()
  const wrapper = mount(CutiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

function ketik(sel: string, nilai: string): void {
  const el = q<HTMLInputElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event('input'))
}


afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
  window.localStorage.clear()
  useToast().clear()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.pengingat.mockResolvedValue({ items: [], total: 0 })
  svc.list.mockImplementation(async () => daftar([]))
  svc.esignStatus.mockResolvedValue({ status: 'aktif', pesan: 'Sertifikat elektronik aktif.' })
})

describe('namaPenandaAtasNama (CR-297)', () => {
  it('AL lebih dulu; AL kosong → PyB; keduanya kosong → teks umum', () => {
    expect(namaPenandaAtasNama({ nama_atasan_langsung: 'Atasan Uji', nama_yang_menyetujui: 'Pejabat Uji' })).toBe('Atasan Uji')
    expect(namaPenandaAtasNama({ nama_atasan_langsung: null, nama_yang_menyetujui: 'Pejabat Uji' })).toBe('Pejabat Uji')
    expect(namaPenandaAtasNama({ nama_atasan_langsung: null, nama_yang_menyetujui: null })).toBe('pejabat penanda tangan')
  })
})

describe('EsignDialog — passphrase', () => {
  async function bukaDialog(props: Record<string, unknown> = {}) {
    const wrapper = mount(EsignDialog, { props: { open: true, subject: 'surat cuti Budi', ...props }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }

  it('CR-250 V5: role dialog berlabel judul, ikon, input berlabel, tanpa tombol tampilkan passphrase', async () => {
    await bukaDialog()
    const dialog = q('[role="dialog"]')!
    expect(dialog.getAttribute('aria-labelledby')).toBeTruthy()
    expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toContain('Tanda tangani')
    expect(q('[data-ui="esign-icon"]')).not.toBeNull()
    const input = q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!
    expect(document.querySelector(`label[for="${input.id}"]`)?.textContent).toContain('Passphrase')
    expect(input.type).toBe('password')
    const tombol = [...dialog.querySelectorAll('button')].map((b) => `${b.textContent} ${b.getAttribute('aria-label') ?? ''}`.toLowerCase())
    expect(tombol.some((t) => /tampil|lihat|show/.test(t))).toBe(false)
    expect(dialog.querySelectorAll('button')).toHaveLength(2)
  })

  it('CR-250 keyboard: submit form mengirim passphrase, fokus awal di dalam dialog (FocusScope radix), Esc menutup', async () => {
    const wrapper = await bukaDialog()
    const dialog = q('[role="dialog"]')!
    expect(dialog.contains(document.activeElement)).toBe(true)

    const input = q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!
    ketik('[data-testid="esign-passphrase"] input', PASS)
    input.form!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(wrapper.emitted('confirm')?.[0]).toEqual([PASS])

    // CR-295 R1: sesudah kirim passphrase dikosongkan → Esc langsung menutup, tanpa konfirmasi.
    dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-295: passphrase sudah diketik tetapi belum dikirim → Esc meminta konfirmasi dulu; "Tutup" baru menutup', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')).toBeUndefined()
    expect(konfirmasiTutup()).not.toBeNull()
    await setujuTutupFormulir()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-295: Esc pada dialog tanpa isian langsung menutup', async () => {
    const wrapper = await bukaDialog()
    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-250 keyboard: Esc tertahan saat memuat (dialog tidak menutup selagi passphrase dikirim)', async () => {
    const wrapper = await bukaDialog({ loading: true })
    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')).toBeUndefined()
  })

  it('CR-295 R1: selama memuat, Esc pada dialog yang sudah diisi diabaikan seluruhnya (tanpa konfirmasi, tanpa update:open)', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    await wrapper.setProps({ loading: true })
    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(wrapper.emitted('update:open')).toBeUndefined()
  })

  it('CR-295 R1: sesudah kirim (passphrase dikosongkan), Batal/Esc tidak lagi meminta konfirmasi', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()
    await wrapper.setProps({ errors: { passphrase: 'Passphrase salah.' } })
    q('[role="dialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-250 galat: aria-invalid pada input, pesan server di V5 Alert, passphrase kosong sesudah galat', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()
    await wrapper.setProps({ errors: { passphrase: 'Passphrase salah.' }, umum: 'Terlalu banyak percobaan tanda tangan. Coba lagi dalam 12 menit.' })
    const input = q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!
    expect(input.getAttribute('aria-invalid')).toBe('true')
    expect(input.value).toBe('')
    const alert = q('[data-testid="esign-error"]')!
    expect(alert.getAttribute('data-appearance')).toBe('v5')
    expect(alert.getAttribute('role')).toBe('alert')
    expect(alert.textContent).toContain('12 menit')
    expect(document.body.innerHTML).not.toContain(PASS)
  })

  it('CR-250 memuat: tombol kirim sibuk dan Batal nonaktif', async () => {
    await bukaDialog({ loading: true })
    const kirim = q<HTMLButtonElement>('[data-testid="esign-confirm"]')!
    expect(kirim.disabled).toBe(true)
    expect(kirim.getAttribute('aria-busy')).toBe('true')
    const batal = [...q('[role="dialog"]')!.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Batal')!
    expect(batal.disabled).toBe(true)
  })

  it('input bertipe password tanpa isi-otomatis', async () => {
    await bukaDialog()
    const input = q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!
    expect(input.type).toBe('password')
    expect(input.autocomplete).toBe('off')
  })

  it('passphrase kosong tidak terkirim dan menampilkan pesan', async () => {
    const wrapper = await bukaDialog()
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()
    expect(wrapper.emitted('confirm')).toBeUndefined()
    expect(q('[data-testid="esign-passphrase"]')?.textContent).toContain('wajib')
  })

  it('submit mengirim passphrase apa adanya lalu mengosongkan input (tidak tersisa di DOM, storage, atau URL)', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(wrapper.emitted('confirm')?.[0]).toEqual([PASS])
    expect(q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!.value).toBe('')
    expect(document.body.innerHTML).not.toContain(PASS)
    expect(JSON.stringify({ ...window.localStorage })).not.toContain(PASS)
    expect(JSON.stringify({ ...window.sessionStorage })).not.toContain(PASS)
    expect(window.location.href).not.toContain(PASS)
  })

  it('menutup dialog mengosongkan input; dibuka lagi tetap kosong', async () => {
    const wrapper = await bukaDialog()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    await wrapper.setProps({ open: false })
    await flushPromises()
    await wrapper.setProps({ open: true })
    await flushPromises()

    expect(q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!.value).toBe('')
  })

  it('galat per kolom: passphrase di bawah input; nip dan status sebagai peringatan; umum', async () => {
    await bukaDialog({
      errors: { passphrase: 'Passphrase salah.', nip: 'Data pejabat belum terdaftar.', status: 'Surat sudah ber-TTE.' },
      umum: 'Gateway tidak tersedia.',
    })
    expect(q('[data-testid="esign-passphrase"]')?.textContent).toContain('Passphrase salah.')
    expect(q('[data-testid="esign-error-nip"]')?.textContent).toContain('belum terdaftar')
    expect(q('[data-testid="esign-error-status"]')?.textContent).toContain('sudah ber-TTE')
    expect(q('[data-testid="esign-error"]')?.textContent).toContain('Gateway')
  })
})

describe('CutiPage — Tanda tangani', () => {
  it('item hanya bila aksi.esign dan berurutan: Tunda → Tanda tangani → Unduh surat → Hapus (danger)', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true, unduh_surat: true, hapus: true }), baris(8, { unduh_surat: true })]))
    const wrapper = await mountPage(Role.SUPER_ADMIN)

    expect((await rowMenuActions(wrapper, 'cuti-actions-7')).map((a) => a.key)).toEqual(['detail', 'esign', 'surat', 'hapus'])
    expect((await rowMenuActions(wrapper, 'cuti-actions-8')).map((a) => a.key)).toEqual(['detail', 'surat'])
  })

  it('alur sukses: passphrase dikirim ke service, dialog menutup, daftar dimuat ulang, passphrase tidak tersisa', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esign.mockResolvedValue(baris(7))
    const wrapper = await mountPage()
    const panggilanAwal = svc.list.mock.calls.length

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(svc.esign).toHaveBeenCalledWith(7, PASS, false)
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Surat cuti ditandatangani secara elektronik.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    expect(svc.list.mock.calls.length).toBeGreaterThan(panggilanAwal)
    expect(document.body.innerHTML).not.toContain(PASS)
    expect(JSON.stringify({ ...window.sessionStorage, ...window.localStorage })).not.toContain(PASS)
  })

  it('422 passphrase/nip/status tampil per kolom; dialog tetap terbuka dan input kosong untuk diulang', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esign.mockRejectedValueOnce(apiError(422, { passphrase: ['Passphrase tidak sesuai.'], nip: ['Data pejabat tidak terdaftar.'], status: ['Surat sudah ber-TTE.'] }))
    const wrapper = await mountPage()

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(q('[data-testid="esign-passphrase"]')?.textContent).toContain('Passphrase tidak sesuai.')
    expect(q('[data-testid="esign-error-nip"]')?.textContent).toContain('tidak terdaftar')
    expect(q('[data-testid="esign-error-status"]')?.textContent).toContain('sudah ber-TTE')
    expect(q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!.value).toBe('')
    expect(document.body.innerHTML).not.toContain(PASS)
  })

  it('403 dan galat tak dikenal → pesan baku Indonesia di dialog', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esign.mockRejectedValueOnce(apiError(403))
    const wrapper = await mountPage()

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(q('[data-testid="esign-error"]')?.textContent).toContain('tidak berhak')
  })
})

describe('CutiPage — dua langkah PyB (F6-18 K1/K3a)', () => {
  it('Setujui tersimpan lalu dialog tanda tangan langsung terbuka bila server mengizinkan aksi.esign', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { proses: true, tangguhkan: true })]))
    svc.process.mockResolvedValue(baris(7, { esign: true }))
    svc.esign.mockResolvedValue(baris(7))
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'setujui', reason_note: '' })
    expect(q('[data-testid="esign-dialog"]')).not.toBeNull()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Pengajuan cuti disetujui. Lanjutkan tanda tangan elektronik.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()

    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()
    expect(svc.esign).toHaveBeenCalledWith(7, PASS, false)
    expect(document.body.innerHTML).not.toContain(PASS)
  })

  it('Tolak tidak pernah meminta passphrase (K3a)', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { proses: true })]))
    svc.process.mockResolvedValue(baris(7, { esign: true }))
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'tolak')
    await flushPromises()
    ketik('[data-testid="approval-reason"]', 'Kuota tidak cukup')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalled()
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
  })

  it('Setujui tanpa hak tanda tangan (bukan penanda tangan) tidak membuka dialog', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { proses: true })]))
    svc.process.mockResolvedValue(baris(7))
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(q('[data-testid="esign-dialog"]')).toBeNull()
  })

  it('tanda tangan gagal 429: pesan tampil, persetujuan tidak diulang', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esign.mockRejectedValueOnce({ ...apiError(429), message: 'Terlalu banyak percobaan tanda tangan. Coba lagi dalam 15 menit.' } as ApiError)
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(q('[data-testid="esign-error"]')?.textContent).toContain('Terlalu banyak percobaan')
    expect(svc.process).not.toHaveBeenCalled()
  })
})

describe('CutiPage — cek sertifikat sebelum passphrase', () => {
  it('sertifikat tidak aktif: pesan tampil, dialog passphrase tidak dibuka', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esignStatus.mockResolvedValue({ status: 'tidak_aktif', pesan: 'Sertifikat elektronik Anda tidak aktif; surat cuti diterbitkan tanpa tanda tangan elektronik.' })
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()

    expect(svc.esignStatus).toHaveBeenCalledWith(7, false)
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
    // CR-249 (D-7): galat aksi baris tampil sebagai toast, bukan notice di atas tabel.
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', expect.stringContaining('tidak aktif')]])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    // CR-249 R1 F-4: cek sertifikat yang gagal tidak memuat ulang daftar (data tidak berubah).
    expect(svc.list.mock.calls.filter((c) => c[0].per_page !== 1)).toHaveLength(1)
  })

  it('layanan tidak terhubung: pesan galat, coba lagi berhasil membuka dialog', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign: true })]))
    svc.esignStatus.mockResolvedValueOnce({ status: 'galat', pesan: 'Layanan tanda tangan elektronik tidak dapat dihubungi. Coba lagi.' })
    const wrapper = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', expect.stringContaining('tidak dapat dihubungi')]])

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign')
    await flushPromises()
    expect(q('[data-testid="esign-dialog"]')).not.toBeNull()
  })
})

describe('CutiPage — TTE atas nama (Q6-40, MAKE-075)', () => {
  it('item ⋮ "Tanda tangani atas nama" hanya bila aksi.esign_atas_nama, sesudah "Tanda tangani"', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign_atas_nama: true, unduh_surat: true }), baris(8, { unduh_surat: true })]))
    const wrapper = await mountPage(Role.SUPER_ADMIN)

    expect((await rowMenuActions(wrapper, 'cuti-actions-7')).map((a) => a.key)).toEqual(['detail', 'esign-atas-nama', 'surat'])
    expect((await rowMenuActions(wrapper, 'cuti-actions-8')).map((a) => a.key)).toEqual(['detail', 'surat'])
  })

  it('Setujui atas nama final lalu dialog atas nama terbuka; passphrase dikirim dengan atas_nama dan tidak tertinggal', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { proses_atas_nama: true })]))
    // CR-297: surat yang difinalkan Super Admin ditandatangani Atasan Langsung.
    svc.process.mockResolvedValue({ ...baris(7, { esign_atas_nama: true }), nama_atasan_langsung: 'Atasan Uji', nama_yang_menyetujui: 'Pejabat Uji' } as CutiItem)
    svc.esign.mockResolvedValue(baris(7))
    const wrapper = await mountPage(Role.SUPER_ADMIN)

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui-atas-nama')
    await flushPromises()
    ketik('[data-testid="approval-reason"]', 'PyB tak terjangkau')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, expect.objectContaining({ aksi: 'setujui', atas_nama: true }))
    expect(svc.esignStatus).toHaveBeenCalledWith(7, true)
    expect(q('[data-testid="esign-dialog"]')).not.toBeNull()
    expect(q('[data-testid="esign-atas-nama"]')?.textContent).toContain('Atasan Uji')
    expect(q('[data-testid="esign-atas-nama"]')?.textContent).not.toContain('Pejabat Uji')

    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(svc.esign).toHaveBeenCalledWith(7, PASS, true)
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
    expect(document.body.innerHTML).not.toContain(PASS)
    expect(JSON.stringify(window.sessionStorage) + JSON.stringify(window.localStorage)).not.toContain(PASS)
  })

  it('menutup dialog atas nama = surat tanpa TTE; ulangi lewat ⋮ memakai mode atas nama', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { esign_atas_nama: true })]))
    svc.esign.mockRejectedValueOnce({ ...apiError(429), message: 'Terlalu banyak percobaan tanda tangan. Coba lagi dalam 15 menit.' } as ApiError)
    const wrapper = await mountPage(Role.SUPER_ADMIN)

    await selectRowAction(wrapper, 'cuti-actions-7', 'esign-atas-nama')
    await flushPromises()
    expect(q('[data-testid="esign-atas-nama"]')).not.toBeNull()
    ketik('[data-testid="esign-passphrase"] input', PASS)
    q<HTMLButtonElement>('[data-testid="esign-confirm"]')!.click()
    await flushPromises()

    expect(svc.esign).toHaveBeenCalledWith(7, PASS, true)
    expect(q('[data-testid="esign-error"]')?.textContent).toContain('Terlalu banyak percobaan')
    expect(q<HTMLInputElement>('[data-testid="esign-passphrase"] input')!.value).toBe('')
    expect(svc.process).not.toHaveBeenCalled()
  })

  it('Tolak atas nama tidak membuka dialog TTE', async () => {
    svc.list.mockImplementation(async () => daftar([baris(7, { proses_atas_nama: true })]))
    svc.process.mockResolvedValue(baris(7, { esign_atas_nama: true }))
    const wrapper = await mountPage(Role.SUPER_ADMIN)

    await selectRowAction(wrapper, 'cuti-actions-7', 'tolak-atas-nama')
    await flushPromises()
    ketik('[data-testid="approval-reason"]', 'Tidak memenuhi syarat')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalled()
    expect(q('[data-testid="esign-dialog"]')).toBeNull()
  })
})
