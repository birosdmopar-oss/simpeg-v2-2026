/**
 * CR-394 — galat formulir Kepegawaian:
 * - Form LKH: pesan "minimal satu kegiatan" (di bawah daftar dan di kotak merah) hilang begitu kegiatan diisi, tanpa Simpan.
 * - Usulan yang pernah ditolak: kirim ulang gagal tanpa galat per isian → layar digulir ke pesan kegagalan BARU, bukan ke
 *   kotak "Alasan penolakan" lama.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/lkh.service', () => ({ lkhService: { create: vi.fn(), update: vi.fn(), detail: vi.fn() } }))
vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn() } }))

import LkhFormDialog from '../components/LkhFormDialog.vue'
import UsulanFormDialog from '../riwayat/UsulanFormDialog.vue'
import type { UsulanConfig } from '../riwayat/usulan.config'
import { lkhService } from '../services/lkh.service'
import type { RiwayatRow } from '../types'

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)

beforeEach(() => setActivePinia(createPinia()))
afterEach(() => {
  document.body.innerHTML = ''
  vi.restoreAllMocks()
})
enableAutoUnmount(afterEach)

describe('CR-394 — Form LKH', () => {
  it('pesan "minimal satu kegiatan" di bawah daftar dan di kotak merah hilang setelah kegiatan diisi, tanpa Simpan lagi', async () => {
    const PESAN = 'Minimal satu kegiatan harus diisi.'
    vi.mocked(lkhService.create).mockRejectedValue({ status: 422, message: 'Validasi gagal.', errors: { kegiatan: [PESAN] }, isNetworkError: false, original: new AxiosError('x') })
    mount(LkhFormDialog, {
      props: { open: true, row: null, opsi: { nip: '199001012020011001', tanggal_minimal: '2026-12-20', tanggal_maksimal: '2026-12-25', atasan: null, punya_jabatan: true } },
      attachTo: document.body,
    })
    await flushPromises()

    q<HTMLFormElement>('[data-testid="lkh-form"]')!.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(lkhService.create).toHaveBeenCalledTimes(1)
    expect(q('[data-testid="lkh-form"] fieldset > p[role="alert"]')?.textContent).toBe(PESAN)
    expect(q('[data-testid="lkh-error"]')?.textContent).toContain(PESAN)

    const kegiatan = q<HTMLTextAreaElement>('[data-testid="lkh-baris-0"] textarea')!
    kegiatan.value = 'Menyusun laporan'
    kegiatan.dispatchEvent(new Event('input'))
    await flushPromises()

    expect(q('[data-testid="lkh-form"] fieldset > p[role="alert"]')).toBeNull()
    expect(q('[data-testid="lkh-error"]')).toBeNull()
    expect(lkhService.create).toHaveBeenCalledTimes(1)
  })
})

describe('CR-394 — Usulan yang pernah ditolak', () => {
  const config: UsulanConfig = { jenis: 'karpeg', title: 'Uji', singular: 'usulan uji', titleMenurutJenisKelamin: null, fields: [], berkas: [{ kolom: 'file_1', label: 'SK CPNS', wajib: false }], ekstensi: ['pdf'] }

  it('gagal kirim ulang tanpa galat per isian → digulir ke pesan kegagalan baru, bukan ke alasan penolakan lama', async () => {
    const digulir: Element[] = []
    Element.prototype.scrollIntoView = function (this: Element): void {
      digulir.push(this)
    }
    const wrapper = mount(UsulanFormDialog, {
      props: { open: true, config, row: { id: 1, reason_note: 'Berkas lama tidak terbaca.' } as unknown as RiwayatRow, serverErrors: null },
      attachTo: document.body,
    })
    await flushPromises()
    expect(q('[data-testid="usulan-alasan"]')?.textContent).toContain('Berkas lama tidak terbaca.')

    await wrapper.setProps({ serverErrors: { fields: {}, umum: ['Terjadi kesalahan. Coba lagi.'], kind: 'other' } })
    await flushPromises()

    const banner = q('[data-testid="usulan-general-error"]')
    expect(banner?.textContent).toContain('Terjadi kesalahan. Coba lagi.')
    expect(digulir).toEqual([banner])
    // @ts-expect-error jsdom tidak punya scrollIntoView; dikembalikan seperti semula
    delete Element.prototype.scrollIntoView
  })
})
