/**
 * CR-345 — Arsip mengikuti Figma Flow 41 (F-01..F-06): kartu folder ber-ikon dalam kotak tint (4 kolom), tombol berikon,
 * dialog Ubah Nama memakai panel V5 dengan kaki bergaris. Alur, teks, dan testid tidak berubah.
 */
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import ArsipEditDialog from '../components/arsip/ArsipEditDialog.vue'
import ArsipFolderGrid from '../components/arsip/ArsipFolderGrid.vue'

const folder = (id: number, label: string, jumlah: number, hilang = 0, tak = 0) => ({
  id_jenis_rwy: id, kode: `k${id}`, label, urutan: id, jumlah, jumlah_hilang: hilang, jumlah_tak_dapat_dibuka: tak,
})

describe('CR-345 — Arsip V5', () => {
  it('F-01: grid folder 4 kolom; tiap kartu = ikon dalam kotak tint, label, jumlah, lencana status tetap', () => {
    const wrapper = mount(ArsipFolderGrid, {
      props: { nip: '199001012015031001', folder: [folder(2, 'Riwayat Pangkat', 4, 1), folder(4, 'Riwayat Pendidikan', 2, 0, 1)], total: 6, totalHilang: 1, totalTakDapatDibuka: 1 },
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    expect(wrapper.get('[data-testid="arsip-folder-grid"]').classes()).toContain('lg:grid-cols-4')
    const kartu = wrapper.get('[data-testid="arsip-folder-2"]')
    expect(kartu.classes()).toEqual(expect.arrayContaining(['rounded-v5-lg', 'min-h-[7.5rem]']))
    expect(kartu.get('span span[aria-hidden="true"]').classes()).toEqual(expect.arrayContaining(['bg-brand-secondary', 'text-brand-primary']))
    expect(kartu.get('[data-testid="arsip-folder-jumlah-2"]').text()).toBe('4 berkas')
    expect(kartu.get('[data-testid="arsip-folder-hilang-2"]').text()).toBe('1 berkas hilang')
    expect(wrapper.get('[data-testid="arsip-folder-tak-dapat-dibuka-4"]').text()).toBe('1 tidak dapat dibuka')
  })

  it('F-04: dialog Ubah Nama = panel V5 (sudut 24, bayangan kaca), kaki bergaris berisi Batal + Simpan berikon', async () => {
    mount(ArsipEditDialog, {
      attachTo: document.body,
      props: { open: true, nip: '199001012015031001', item: { id_attachment: 1, nama_arsip: 'SK CPNS', tag: 'SK CPNS', jenis_riwayat: 'Riwayat Pangkat' } as never },
    })
    await flushPromises()
    const panel = document.body.querySelector('[data-testid="arsip-edit-dialog"]') as HTMLElement
    expect(panel.className).toContain('rounded-v5-xl')
    expect(panel.className).toContain('shadow-v5-glass-thick')
    const simpan = panel.querySelector('[data-testid="arsip-edit-simpan"]') as HTMLElement
    expect(simpan.textContent?.trim()).toBe('Simpan')
    expect(simpan.querySelector('svg')).not.toBeNull()
    expect(simpan.parentElement?.className).toContain('border-t')
    document.body.innerHTML = ''
  })
})
