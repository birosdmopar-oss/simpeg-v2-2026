/**
 * CR-354 (UAT T-03) — SaldoCutiFormDialog: kolom wajib kosong tidak lagi tersimpan sebagai 0 (tambah dan ubah), angka 0 yang
 * diketik tetap sah, dan tambah untuk semua pegawai menunggu konfirmasi. Service di-mock.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/cutiSaldo.service', () => ({ cutiSaldoService: { list: vi.fn(), tambah: vi.fn(), ubah: vi.fn(), hapus: vi.fn() } }))

import { UiSelect } from '@/shared/ui'

import PegawaiPicker from '../components/PegawaiPicker.vue'
import SaldoCutiFormDialog from '../components/SaldoCutiFormDialog.vue'
import { cutiSaldoService, type SaldoCuti } from '../services/cutiSaldo.service'

const svc = vi.mocked(cutiSaldoService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const konfirmasi = () => q('[role="alertdialog"]')
const tombol = (teks: string) => [...konfirmasi()!.querySelectorAll('button')].find((b) => b.textContent?.trim() === teks)!
const SALDO = ['saldo-sisa', 'saldo-n1', 'saldo-n2', 'saldo-utang']

const BARIS: SaldoCuti = {
  id: 12,
  nip: '198001012005011001',
  nama: 'Budi Santoso',
  tahun: 2026,
  sisa_cuti: 12,
  sisa_cuti_n1: 3,
  sisa_cuti_n2: 0,
  sisa_cuti_ditangguhkan: 0,
  utang_cuti: 0,
  jabatan: 'Staf',
  satker: 'Satker A',
}

async function buka(row: SaldoCuti | null = null) {
  const w = mount(SaldoCutiFormDialog, { props: { open: true, row, tahunAwal: 2026 }, global: { stubs: { RouterLink: true } }, attachTo: document.body })
  await flushPromises()
  return w
}

async function isi(testid: string, nilai: string) {
  const el = q(`[data-testid="${testid}"]`)!
  const input = el instanceof HTMLInputElement ? el : el.querySelector('input')!
  input.value = nilai
  input.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}

async function simpan() {
  q('[data-testid="saldo-form"]')!.dispatchEvent(new Event('submit'))
  await flushPromises()
}

afterEach(() => {
  document.body.innerHTML = ''
})
// Didaftarkan terakhir = dijalankan lebih dulu: lepas komponen sebelum body dikosongkan.
enableAutoUnmount(afterEach)
beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.tambah.mockResolvedValue({} as never)
  svc.ubah.mockResolvedValue(undefined as never)
})

describe('SaldoCutiFormDialog (CR-354)', () => {
  it('tambah dengan kolom kosong: "Wajib diisi." di tiap kolom, tanpa konfirmasi dan tanpa permintaan', async () => {
    await buka()
    await isi('saldo-sisa', '12')
    await simpan()

    expect((q('[data-testid="saldo-form"]')!.textContent!.match(/Wajib diisi\./g) ?? []).length).toBe(3)
    expect(konfirmasi()).toBeNull()
    expect(svc.tambah).not.toHaveBeenCalled()
  })

  it('semua pegawai: konfirmasi memuat tahun dan angka; Batal tidak menyimpan, Ya menyimpan sekali; 0 yang diketik sah', async () => {
    const w = await buka()
    for (const [i, id] of SALDO.entries()) await isi(id, ['12', '6', '0', '0'][i]!)
    await simpan()

    expect(konfirmasi()!.textContent).toContain('Saldo tahun 2026 untuk semua pegawai aktif dalam lingkup: Sisa Cuti (N) 12, (N-1) 6, (N-2) 0, Utang Cuti 0.')
    tombol('Batal').click()
    await flushPromises()
    expect(konfirmasi()).toBeNull()
    expect(svc.tambah).not.toHaveBeenCalled()
    expect(w.emitted('update:open')).toBeUndefined()

    await simpan()
    tombol('Ya, simpan').click()
    await flushPromises()
    expect(svc.tambah).toHaveBeenCalledTimes(1)
    expect(svc.tambah).toHaveBeenCalledWith({ target: 1, tahun: 2026, sisa_cuti: 12, sisa_cuti_n1: 6, sisa_cuti_n2: 0, utang_cuti: 0 })
    expect(w.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('satu pegawai: langsung menyimpan tanpa konfirmasi', async () => {
    const w = await buka()
    w.findComponent(UiSelect).vm.$emit('update:modelValue', '2')
    await flushPromises()
    w.findComponent(PegawaiPicker).vm.$emit('pilih', '198001012005011001')
    for (const id of SALDO) await isi(id, '0')
    await simpan()

    expect(konfirmasi()).toBeNull()
    expect(svc.tambah).toHaveBeenCalledWith(expect.objectContaining({ target: 2, nip: '198001012005011001', sisa_cuti: 0 }))
  })

  it('ubah: kolom yang dikosongkan ditolak; setelah diisi tersimpan tanpa konfirmasi', async () => {
    await buka(BARIS)
    await isi('saldo-n1', '')
    await simpan()
    expect(q('[data-testid="saldo-form"]')!.textContent).toContain('Wajib diisi.')
    expect(svc.ubah).not.toHaveBeenCalled()

    await isi('saldo-n1', '0')
    await simpan()
    expect(konfirmasi()).toBeNull()
    expect(svc.ubah).toHaveBeenCalledWith(12, expect.objectContaining({ sisa_cuti: 12, sisa_cuti_n1: 0 }))
  })

  it('CR-362: ubah mengirim saldo awal; 409 menampilkan pesan, dialog tetap terbuka, daftar diminta segar', async () => {
    svc.ubah.mockRejectedValue({ status: 409, message: 'Saldo cuti ini sudah berubah.', isNetworkError: false, original: new Error('x') })
    const w = await buka(BARIS)
    await isi('saldo-sisa', '10')
    await simpan()
    expect(svc.ubah).toHaveBeenCalledWith(
      12,
      expect.objectContaining({ sisa_cuti: 10, awal: { sisa_cuti: 12, sisa_cuti_n1: 3, sisa_cuti_n2: 0, utang_cuti: 0, sisa_cuti_ditangguhkan: 0 } }),
    )
    expect(q('[data-testid="saldo-form"]')!.textContent).toContain('Saldo cuti ini sudah berubah.')
    expect(w.emitted('basi')).toHaveLength(1)
    expect(w.emitted('update:open')).toBeUndefined()
  })
})

describe('SaldoCutiFormDialog — CR-396 (U-60)', () => {
  it('Pegawai kosong ditandai bersama kolom angka yang kosong', async () => {
    const w = await buka()
    w.findAllComponents(UiSelect).find((s) => s.props('options')?.some((o) => o.value === '2'))!.vm.$emit('update:modelValue', '2')
    await flushPromises()
    await simpan()
    expect(w.findComponent(PegawaiPicker).props('error')).toBe('Silakan pilih pegawai.')
    expect((q('[data-testid="saldo-form"]')!.textContent!.match(/Wajib diisi\./g) ?? []).length).toBe(4)
    expect(svc.tambah).not.toHaveBeenCalled()
  })
})
