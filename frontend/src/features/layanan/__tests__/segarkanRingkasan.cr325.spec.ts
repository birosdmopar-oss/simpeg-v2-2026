/**
 * CR-325 (N7) — sesudah setujui/tolak pengajuan Cuti / PMK / Studi (TB/IB), angka lonceng "Butuh approval" dimuat ulang
 * (`segarkanRingkasanNotifikasi`) tanpa menunggu polling.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const segarkan = vi.hoisted(() => vi.fn(async () => undefined))
vi.mock('@/features/notifikasi/composables/useRingkasanNotifikasi', () => ({ segarkanRingkasanNotifikasi: segarkan }))
vi.mock('../services/cuti.service', () => ({ cutiService: { process: vi.fn() } }))
vi.mock('../services/pmk.service', () => ({ pmkService: { process: vi.fn() } }))

import StudiProsesDialog from '../components/StudiProsesDialog.vue'
import { useCutiAksi } from '../composables/useCutiAksi'
import { usePmkAksi } from '../composables/usePmkAksi'
import { cutiService } from '../services/cuti.service'
import { pmkService } from '../services/pmk.service'
import type { StudiService } from '../services/studi.service'
import { STUDI_CONFIG } from '../studiConfig'
import type { CutiItem, PmkItem } from '../types'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  segarkan.mockClear()
})

describe('CR-325 — lonceng dimuat ulang sesudah setujui/tolak', () => {
  it('Cuti: proses sukses → segarkan; proses gagal → tidak', async () => {
    vi.mocked(cutiService.process).mockResolvedValueOnce({ id: 7 } as never).mockRejectedValueOnce(new Error('x'))
    const aksi = useCutiAksi(vi.fn())
    aksi.pilih('setujui', { id: 7 } as CutiItem)

    await aksi.proses({ aksi: 'setujui' })
    expect(segarkan).toHaveBeenCalledTimes(1)

    await aksi.proses({ aksi: 'setujui' })
    expect(segarkan).toHaveBeenCalledTimes(1)
  })

  it('PMK: proses sukses → segarkan; gagal → tidak', async () => {
    vi.mocked(pmkService.process).mockResolvedValueOnce({} as never).mockRejectedValueOnce(new Error('x'))
    const aksi = usePmkAksi(vi.fn())
    aksi.pilih('setujui', { id: 3 } as PmkItem)

    await aksi.proses({})
    expect(segarkan).toHaveBeenCalledTimes(1)

    await aksi.proses({})
    expect(segarkan).toHaveBeenCalledTimes(1)
  })

  it('Studi: dialog proses sukses → segarkan', async () => {
    const service = { proses: vi.fn().mockResolvedValue(undefined) } as unknown as StudiService
    mount(StudiProsesDialog, {
      props: { open: true, row: { id: 5 } as never, aksi: 'tolak', cfg: STUDI_CONFIG.tb, service },
      attachTo: document.body,
    })
    await flushPromises()

    document.body.querySelector('[data-testid="tb-proses-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()

    expect(vi.mocked(service.proses)).toHaveBeenCalledTimes(1)
    expect(segarkan).toHaveBeenCalledTimes(1)
  })
})
