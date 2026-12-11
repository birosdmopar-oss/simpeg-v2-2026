/** MAKE-505 AC-D04.3 — dialog unggah: berkas diperiksa di klien (jenis, 10 MB), alasan versi wajib saat mengganti. */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return { ...mod, disiplinService: { unggahDokumen: vi.fn() } }
})

import UnggahDokumenDialog from '../components/UnggahDokumenDialog.vue'
import { disiplinService } from '../services/disiplin.service'
import type { Dokumen } from '../types'

import { referensi } from './fixture'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const aktif: Dokumen = {
  id: 11,
  id_kasus: 7,
  kode: 'D2.1',
  versi: 1,
  nomor: null,
  tanggal: null,
  penandatangan: null,
  kode_alasan: null,
  nama_berkas: 'ba.pdf',
  ukuran: 1000,
  mime: 'application/pdf',
  diunggah_peran: 'pic',
  dibuat_pada: '2026-12-01T01:00:00Z',
}

function pasang(dokAktif: Dokumen | null) {
  const w = mount(UnggahDokumenDialog, {
    props: { open: false, idKasus: 7, kode: 'D2.1', nama: 'Berita acara', aktif: dokAktif, kodeAlasan: referensi.kode_alasan },
    attachTo: document.body,
  })
  return w
}

function pilihBerkas(file: File): void {
  const input = q<HTMLInputElement>('[data-testid="disiplin-unggah-dialog"] input[type="file"]')!
  Object.defineProperty(input, 'files', { value: [file], configurable: true })
  input.dispatchEvent(new Event('change'))
}

async function kirim(): Promise<void> {
  q<HTMLButtonElement>('[data-testid="disiplin-unggah-kirim"]')!.click()
  await flushPromises()
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('AC-D04.3 dialog unggah dokumen', () => {
  it('menolak berkas lebih dari 10 MB dan ekstensi lain di klien (tanpa request)', async () => {
    const w = pasang(null)
    await w.setProps({ open: true })
    await flushPromises()
    pilihBerkas(new File([new Uint8Array(10 * 1024 * 1024 + 1)], 'besar.pdf'))
    await flushPromises()
    expect(q('[data-testid="disiplin-unggah-dialog"]')!.textContent).toContain('Ukuran berkas melebihi 10 MB.')
    pilihBerkas(new File(['x'], 'catatan.docx'))
    await flushPromises()
    expect(q('[data-testid="disiplin-unggah-dialog"]')!.textContent).toContain('pdf, jpg, jpeg, png')
    await kirim()
    expect(q('[data-testid="disiplin-unggah-galat-berkas"]')!.textContent).toBe('Pilih berkas yang akan diunggah.')
    expect(svc.unggahDokumen).not.toHaveBeenCalled()
  })

  it('unggahan pertama tanpa alasan versi; berkas sah dikirim', async () => {
    svc.unggahDokumen.mockResolvedValue({ ...aktif, versi: 1 })
    const w = pasang(null)
    await w.setProps({ open: true })
    await flushPromises()
    expect(q('[data-testid="disiplin-unggah-alasan"]')).toBeNull()
    pilihBerkas(new File(['%PDF'], 'ba.pdf'))
    await flushPromises()
    await kirim()
    expect(svc.unggahDokumen).toHaveBeenCalledWith(7, expect.objectContaining({ kode: 'D2.1', alasan_versi: '' }))
    expect(w.emitted('terunggah')).toHaveLength(1)
  })

  it('mengganti versi meminta alasan versi K02–K04', async () => {
    svc.unggahDokumen.mockResolvedValue({ ...aktif, versi: 2 })
    const w = pasang(aktif)
    await w.setProps({ open: true })
    await flushPromises()
    expect(q('[role="dialog"]')!.textContent).toContain('Ganti versi D2.1')
    pilihBerkas(new File(['%PDF'], 'ba2.pdf'))
    await flushPromises()
    await kirim()
    expect(q('[data-testid="disiplin-unggah-dialog"]')!.textContent).toContain('Alasan versi baru wajib dipilih.')
    expect(svc.unggahDokumen).not.toHaveBeenCalled()
    const native = q<HTMLSelectElement>('[data-testid="disiplin-unggah-dialog"] select')!
    expect([...native.options].map((o) => o.value)).toContain('K02')
    expect([...native.options].map((o) => o.value)).not.toContain('H01')
  })
})
