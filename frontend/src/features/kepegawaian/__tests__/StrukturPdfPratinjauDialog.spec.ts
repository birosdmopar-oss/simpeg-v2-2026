/**
 * CR-337: dialog pratinjau PDF Struktur Organisasi — ambil PDF (pilihan + bulan), tampil di iframe `blob:`, Unduh tanpa
 * permintaan kedua, galat + Muat Ulang, object URL dicabut saat ditutup.
 */
import { DOMWrapper, enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/struktur.service', () => ({ strukturService: { bagan: vi.fn(), pdf: vi.fn() } }))

import { useToast } from '@/shared/ui'

import StrukturPdfPratinjauDialog from '../components/StrukturPdfPratinjauDialog.vue'
import { strukturService } from '../services/struktur.service'

import { apiError } from './fixtures'

const pdf = vi.mocked(strukturService.pdf)
const badan = () => new DOMWrapper(document.body)
const BERKAS = { blob: new Blob(['%PDF'], { type: 'application/pdf' }), nama: 'struktur.pdf' }

function pasang(open = true) {
  return mount(StrukturPdfPratinjauDialog, {
    props: { open, idUnitSatker: '12', bulan: '2026-12', judul: 'Kementerian Uji' },
    attachTo: document.body,
  })
}

beforeEach(() => {
  pdf.mockReset()
  Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:pratinjau'), revokeObjectURL: vi.fn() })
})
afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('StrukturPdfPratinjauDialog (CR-337)', () => {
  it('dibuka: memuat (spinner berlabel) lalu PDF tampil di iframe blob; judul dialog dan keterangan unit', async () => {
    let selesai!: (v: typeof BERKAS) => void
    pdf.mockReturnValue(new Promise((r) => (selesai = r)))
    pasang()
    await flushPromises()
    expect(pdf).toHaveBeenCalledWith('12', '2026-12')
    expect(badan().get('[data-testid="struktur-pratinjau-memuat"] [role="status"]').text()).toBe('Menyiapkan PDF')
    expect(badan().get('[data-testid="struktur-pratinjau-unduh"]').attributes('disabled')).toBeDefined()

    selesai(BERKAS)
    await flushPromises()
    const iframe = badan().get('[data-testid="struktur-pratinjau-pdf"]')
    expect(iframe.attributes('src')).toBe('blob:pratinjau')
    expect(iframe.attributes('title')).toBe('Pratinjau PDF Struktur Organisasi')
    expect(badan().get('[role="dialog"]').text()).toContain('Kementerian Uji')
    const blob = vi.mocked(URL.createObjectURL).mock.calls[0][0] as Blob
    expect(blob.type).toBe('application/pdf')
  })

  it('Unduh PDF di dialog menyimpan berkas yang sudah diambil tanpa permintaan kedua', async () => {
    pdf.mockResolvedValue(BERKAS)
    pasang()
    await flushPromises()
    const klik = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    await badan().get('[data-testid="struktur-pratinjau-unduh"]').trigger('click')
    expect(klik).toHaveBeenCalledTimes(1)
    expect(pdf).toHaveBeenCalledTimes(1)
    // CR-349 (frame "Setelah diunduh"): toast sukses dengan nama berkas.
    const toast = useToast().items.value.at(-1)
    expect(toast).toMatchObject({ type: 'success', title: 'PDF berhasil diunduh', message: 'struktur.pdf tersimpan di perangkat Anda.' })
    klik.mockRestore()
  })

  it('galat: pesan + Muat Ulang memanggil ulang; tanpa iframe', async () => {
    pdf.mockRejectedValueOnce(apiError(500)).mockResolvedValueOnce(BERKAS)
    pasang()
    await flushPromises()
    expect(badan().get('[data-testid="struktur-pratinjau-galat"]').text()).toContain('Gagal menyiapkan PDF')
    expect(badan().find('[data-testid="struktur-pratinjau-pdf"]').exists()).toBe(false)
    await badan().get('[data-testid="struktur-pratinjau-ulang"]').trigger('click')
    await flushPromises()
    expect(pdf).toHaveBeenCalledTimes(2)
    expect(badan().find('[data-testid="struktur-pratinjau-pdf"]').exists()).toBe(true)
  })

  it('ditutup: object URL dicabut; tertutup sejak awal tidak mengambil PDF', async () => {
    pdf.mockResolvedValue(BERKAS)
    const w = pasang()
    await flushPromises()
    await w.setProps({ open: false })
    await flushPromises()
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:pratinjau')

    pdf.mockClear()
    pasang(false)
    await flushPromises()
    expect(pdf).not.toHaveBeenCalled()
  })
})
