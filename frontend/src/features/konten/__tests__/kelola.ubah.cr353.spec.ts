/**
 * CR-353 (UAT T-21) — ubah popup/banner memakai `POST konten/{jenis}/{id}` multipart TANPA `_method`: rute server hanya POST,
 * sedangkan `_method=PUT` membuat server mencari rute PUT yang tidak ada (404 "Endpoint tidak ditemukan.").
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const post = vi.hoisted(() => vi.fn())
vi.mock('@/lib/axios', async (orig) => ({ ...(await orig<object>()), api: { post } }))

import { kelolaService } from '../services/kelola.service'

const form = {
  keterangan: 'Uji',
  url: '',
  tgl_mulai: '2026-12-01',
  jam_mulai: '08:00',
  tgl_akhir: '2026-12-31',
  jam_akhir: '17:00',
  target: { unit_satker: [], pegawai: [], kecuali: [] },
}

describe('kelolaService.update (CR-353)', () => {
  beforeEach(() => {
    post.mockReset()
    post.mockResolvedValue({ data: { id: '5', tgl_mulai: '2026-12-01 08:00:00', tgl_akhir: '2026-12-31 17:00:00' } })
  })

  it.each(['popup', 'banner'] as const)('%s: POST ke id, tanpa _method, berkas hanya bila diganti', async (jenis) => {
    const layanan = kelolaService(jenis)
    await layanan.update('5', form, null)
    await layanan.update('5', form, new File(['x'], 'baru.png', { type: 'image/png' }))

    expect(post.mock.calls.map((c) => c[0])).toEqual([`/konten/${jenis}/5`, `/konten/${jenis}/5`])
    const [tanpa, dengan] = post.mock.calls.map((c) => c[1] as FormData)
    expect(tanpa!.has('_method')).toBe(false)
    expect(tanpa!.get('keterangan')).toBe('Uji')
    expect(tanpa!.has('berkas')).toBe(false)
    expect((dengan!.get('berkas') as File).name).toBe('baru.png')
  })
})
