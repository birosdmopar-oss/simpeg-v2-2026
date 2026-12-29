/** CR-361: lampiran wajib bersyarat di dialog Lampiran mengikuti isi barisnya (KTP tidak wajib untuk alamat kantor). */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/lampiran.service', () => ({ lampiranService: { list: vi.fn().mockResolvedValue([]), upload: vi.fn(), download: vi.fn(), remove: vi.fn() } }))

import ArsipTable from '../components/ArsipTable.vue'
import alamat from '../riwayat/jenis/alamat'
import RiwayatLampiranDialog from '../riwayat/RiwayatLampiranDialog.vue'
import type { RiwayatRow } from '../types'

import { descriptor, NIP } from './fixtures'

enableAutoUnmount(afterEach)

async function wajib(nilai: RiwayatRow | null): Promise<boolean | undefined> {
  const w = mount(RiwayatLampiranDialog, {
    props: { open: true, nip: NIP, config: alamat, descriptor: descriptor('alamat', 'Data Alamat'), idEntri: '1', subject: 'Alamat', nilai },
    attachTo: document.body,
  })
  await flushPromises()
  return w.findComponent(ArsipTable).props('aturan')?.wajib
}

describe('RiwayatLampiranDialog — wajib menurut baris', () => {
  it('alamat rumah tetap wajib, alamat kantor tidak, tanpa isi baris memakai aturan dasarnya', async () => {
    expect(await wajib({ jenis_alamat: '1' } as unknown as RiwayatRow)).toBe(true)
    expect(await wajib({ jenis_alamat: 3 } as unknown as RiwayatRow)).toBe(false)
    expect(await wajib(null)).toBe(true)
  })
})
