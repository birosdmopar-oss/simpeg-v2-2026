/**
 * CR-256 — kolom berkas riwayat/usulan = penanda `{ada, format}` dari server (path tidak pernah sampai ke klien):
 * helper `penandaBerkas`, dialog berkas kolom (tombol Unduh hanya bila `ada`, nama unduhan dari `format`), dan form usulan
 * (berkas wajib saat ubah bila `ada` false; petunjuk "Sudah ada" hanya bila `ada` true).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn() } }))
vi.mock('../riwayat/riwayat.service', () => ({ riwayatService: { unduhKolomBerkas: vi.fn() } }))

import BerkasKolomDialog from '../riwayat/BerkasKolomDialog.vue'
import { adaBerkas, penandaBerkas } from '../riwayat/penandaBerkas'
import { riwayatService } from '../riwayat/riwayat.service'
import UsulanFormDialog from '../riwayat/UsulanFormDialog.vue'
import type { UsulanConfig } from '../riwayat/usulan.config'

afterEach(() => {
  document.body.innerHTML = ''
  vi.restoreAllMocks()
})
enableAutoUnmount(afterEach)

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)

describe('penandaBerkas', () => {
  it('membaca penanda server; format hanya ekstensi wajar dan hanya bila ada', () => {
    expect(penandaBerkas({ ada: true, format: 'pdf' })).toEqual({ ada: true, format: 'pdf' })
    expect(penandaBerkas({ ada: true, format: null })).toEqual({ ada: true, format: null })
    expect(penandaBerkas({ ada: false, format: 'pdf' })).toEqual({ ada: false, format: null })
    expect(penandaBerkas({ ada: true, format: '../../etc' })).toEqual({ ada: true, format: null })
    expect(penandaBerkas({ ada: 'ya', format: 'pdf' })).toEqual({ ada: false, format: null })
  })

  it('kosong/null/array = tidak ada; teks lama hanya "ada" tanpa format (tidak ditafsirkan sebagai path)', () => {
    for (const nilai of [null, undefined, '', '   ', [], 0, false]) expect(adaBerkas(nilai)).toBe(false)
    expect(penandaBerkas('arsip/contoh/berkas.pdf')).toEqual({ ada: true, format: null })
  })
})

describe('BerkasKolomDialog — penanda {ada, format}', () => {
  const berkas = [
    { kolom: 'file_1', label: 'SK CPNS', wajib: true },
    { kolom: 'file_2', label: 'SK PNS', wajib: true },
    { kolom: 'file_3', label: 'SPMT', wajib: false },
  ]
  const row = { id_riwayat_karpeg: 7, status: 1, file_1: { ada: true, format: 'docx' }, file_2: { ada: false, format: null }, file_3: { ada: true, format: null } }

  it('Unduh hanya untuk kolom yang ada; nama unduhan memakai format server (cadangan "bin")', async () => {
    vi.mocked(riwayatService.unduhKolomBerkas).mockResolvedValue(new Blob(['x']))
    Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined })
    const nama: string[] = []
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nama.push(this.download)
    })
    mount(BerkasKolomDialog, { props: { open: true, nip: '1', jenis: 'karpeg', idBaris: '7', row, berkas, subject: 'usulan uji' }, attachTo: document.body })
    await flushPromises()

    expect(q('[data-testid="berkas-unduh-file_1"]')).not.toBeNull()
    expect(q('[data-testid="berkas-unduh-file_2"]')).toBeNull()
    expect(q('[data-testid="berkas-unduh-file_3"]')).not.toBeNull()

    q<HTMLButtonElement>('[data-testid="berkas-unduh-file_1"]')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="berkas-unduh-file_3"]')!.click()
    await flushPromises()

    expect(riwayatService.unduhKolomBerkas).toHaveBeenNthCalledWith(1, '1', 'karpeg', '7', 'file_1')
    expect(nama).toEqual(['SK CPNS.docx', 'SPMT.bin'])

    // CR-256 R1 (F-5): tanpa `format`, ekstensi diambil dari tipe blob server sebelum cadangan "bin".
    vi.mocked(riwayatService.unduhKolomBerkas).mockResolvedValueOnce(new Blob(['x'], { type: 'application/pdf' }))
    q<HTMLButtonElement>('[data-testid="berkas-unduh-file_3"]')!.click()
    await flushPromises()
    expect(nama).toEqual(['SK CPNS.docx', 'SPMT.bin', 'SPMT.pdf'])
  })
})

describe('UsulanFormDialog — penanda {ada, format}', () => {
  const config: UsulanConfig = {
    jenis: 'karpeg',
    title: 'Uji',
    singular: 'usulan uji',
    titleMenurutJenisKelamin: null,
    fields: [],
    berkas: [
      { kolom: 'file_1', label: 'SK CPNS', wajib: true },
      { kolom: 'file_2', label: 'SK PNS', wajib: true },
    ],
    batas_mb: 5,
    ekstensi: ['pdf'],
  }

  it('ubah: kolom yang sudah ada tidak wajib dan diberi petunjuk; kolom dengan ada=false tetap wajib tanpa petunjuk', async () => {
    const wrapper = mount(UsulanFormDialog, {
      props: { open: true, config, row: { id_riwayat_karpeg: 7, status: 2, file_1: { ada: true, format: 'pdf' }, file_2: { ada: false, format: null } } },
      attachTo: document.body,
    })
    await flushPromises()

    const k1 = q('[data-testid="usulan-berkas-file_1"]')!
    const k2 = q('[data-testid="usulan-berkas-file_2"]')!
    expect(k1.textContent).toContain('Sudah ada')
    expect(k1.textContent).not.toContain('SK CPNS *')
    expect(k2.textContent).not.toContain('Sudah ada')
    expect(k2.textContent).toContain('SK PNS *')

    q('#usulan-form')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(q('[data-testid="usulan-berkas-error-file_1"]')).toBeNull()
    expect(q('[data-testid="usulan-berkas-error-file_2"]')?.textContent).toContain('wajib diunggah')
    expect(wrapper.emitted('submit')).toBeUndefined()
  })
})
