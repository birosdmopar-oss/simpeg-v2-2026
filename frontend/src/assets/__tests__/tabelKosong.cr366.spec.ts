import { describe, expect, it } from 'vitest'

const berkas = import.meta.glob<string>('../../**/*.vue', { query: '?raw', import: 'default', eager: true })

/** CR-366 (L-10): pesan tabel kosong menempel di area yang terlihat, tidak di tengah tabel yang lebih lebar dari HP. */
describe('pesan tabel kosong', () => {
  it('selalu memakai pembungkus .isi-kosong atau UiStateMessage', () => {
    const salah: string[] = []
    let diperiksa = 0
    for (const [nama, isi] of Object.entries(berkas)) {
      for (const m of isi.matchAll(/<td\b[^>]*colspan[^>]*>([\s\S]*?)<\/td>/g)) {
        if (!/(Belum ada|Tidak ada|tidak berisi)/.test(m[1])) continue
        diperiksa++
        if (!/^\s*<(div|p)[^>]*class="isi-kosong|StateMessage/.test(m[1])) salah.push(`${nama}: ${m[1].trim().slice(0, 60)}`)
      }
    }
    expect(diperiksa).toBeGreaterThan(15)
    expect(salah).toEqual([])
  })
})
