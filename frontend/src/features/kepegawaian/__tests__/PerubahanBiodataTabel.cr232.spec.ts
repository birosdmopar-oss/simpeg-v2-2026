/** PerubahanBiodataTabel V5 (CR-232, Figma `2446:36005`): header abu; kolom "Diajukan" disorot `warning-soft`; judul tetap main. */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import PerubahanBiodataTabel from '../components/PerubahanBiodataTabel.vue'

describe('PerubahanBiodataTabel V5', () => {
  const perubahan = [
    { kolom: 'no_hp', lama: '0811', baru: '0822' },
    { kolom: 'foto', lama: false, baru: true },
  ]

  it('judul kolom tetap main, header abu, kolom Diajukan disorot (header + semua sel)', () => {
    const w = mount(PerubahanBiodataTabel, { props: { perubahan } })
    const th = w.findAll('thead th')
    expect(th.map((t) => t.text())).toEqual(['Kolom', 'Sekarang', 'Diajukan'])
    expect(w.get('thead tr').classes()).toContain('bg-slate-50')
    expect(th[2].classes()).toContain('bg-warning-soft')
    const sorot = w.findAll('[data-ui="kolom-diajukan"]')
    expect(sorot).toHaveLength(1 + perubahan.length)
    expect(sorot.every((e) => e.classes().includes('bg-warning-soft'))).toBe(true)
    expect(w.get('[data-kolom="no_hp"] td:nth-child(3)').text()).toBe('0822')
    expect(w.get('[data-kolom="no_hp"] td:nth-child(2)').classes()).not.toContain('bg-warning-soft')
  })

  it('CR-361: kode jenis kelamin dan status pernikahan tampil sebagai teks', () => {
    const w = mount(PerubahanBiodataTabel, {
      props: { perubahan: [{ kolom: 'jenis_kelamin', lama: 1, baru: '2' }, { kolom: 'status_pernikahan', lama: '2', baru: 1 }] },
    })
    const sel = (k: string) => w.findAll(`[data-kolom="${k}"] td`).slice(1).map((e) => e.text())
    expect(sel('jenis_kelamin')).toEqual(['Laki-laki', 'Perempuan'])
    expect(sel('status_pernikahan')).toEqual(['Tidak Menikah', 'Menikah'])
  })

  it('tanpa perubahan → teks bantu, tanpa tabel', () => {
    const w = mount(PerubahanBiodataTabel, { props: { perubahan: [] } })
    expect(w.text()).toContain('Tidak ada kolom yang berubah.')
    expect(w.find('table').exists()).toBe(false)
  })
})

describe('PerubahanBiodataTabel — nilai panjang', () => {
  it('sel data boleh patah di mana saja (email/URL tanpa spasi tidak terpotong di layar sempit)', () => {
    const w = mount(PerubahanBiodataTabel, { props: { perubahan: [{ kolom: 'email', lama: null, baru: 'nama.panjang.sekali@subdomain.kementerian-pariwisata.go.id' }] } })
    const sel = w.findAll('tbody td')
    expect(sel).toHaveLength(3)
    expect(sel.slice(1).every((td) => td.classes().includes('[overflow-wrap:anywhere]'))).toBe(true)
    // CR-388: nama kolom (mis. "Kabupaten/Kota") tidak dipatah di tengah kata.
    expect(sel[0]!.classes()).toContain('break-words')
  })
})
