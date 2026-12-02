/**
 * CR-206: garis progres perpindahan halaman — tampil hanya bila perpindahan melewati ambang (bawaan 150 ms), hilang
 * seketika saat selesai/gagal; garis aria-hidden + status sr-only "Memuat halaman"; animasi hanya motion-safe.
 */
import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { UiNavProgress } from '..'

beforeEach(() => vi.useFakeTimers())
afterEach(() => vi.useRealTimers())

const ada = (w: ReturnType<typeof mount>) => w.find('[data-ui="nav-progress"]').exists()

describe('UiNavProgress (CR-206)', () => {
  it('perpindahan lambat: belum tampil sebelum 150 ms, tampil sesudahnya, hilang seketika saat selesai', async () => {
    const w = mount(UiNavProgress, { props: { aktif: false } })
    await w.setProps({ aktif: true })
    vi.advanceTimersByTime(149)
    await w.vm.$nextTick()
    expect(ada(w)).toBe(false)
    vi.advanceTimersByTime(1)
    await w.vm.$nextTick()
    expect(ada(w)).toBe(true)
    await w.setProps({ aktif: false })
    expect(ada(w)).toBe(false)
  })

  it('perpindahan cepat (< ambang) tidak pernah menampilkan garis', async () => {
    const w = mount(UiNavProgress, { props: { aktif: false } })
    await w.setProps({ aktif: true })
    vi.advanceTimersByTime(100)
    await w.setProps({ aktif: false })
    vi.advanceTimersByTime(500)
    await w.vm.$nextTick()
    expect(ada(w)).toBe(false)
  })

  it('a11y: garis aria-hidden, status sr-only "Memuat halaman"; ambang & label bisa diatur', async () => {
    const w = mount(UiNavProgress, { props: { aktif: true, tunda: 50, label: 'Memuat' } })
    vi.advanceTimersByTime(50)
    await w.vm.$nextTick()
    expect(w.get('[aria-hidden="true"]').classes()).toEqual(expect.arrayContaining(['fixed', 'top-0', 'pointer-events-none']))
    const status = w.get('[role="status"]')
    expect(status.classes()).toContain('sr-only')
    expect(status.text()).toBe('Memuat')
  })

  it('warna brand V5 dan lebar garis animasi hanya motion-safe', async () => {
    const w = mount(UiNavProgress, { props: { aktif: true, tunda: 0 } })
    vi.advanceTimersByTime(0)
    await w.vm.$nextTick()
    const garis = w.get('.nav-progress-garis')
    expect(garis.classes()).toEqual(expect.arrayContaining(['bg-brand-primary', 'w-full', 'motion-safe:w-2/5']))
  })

  it('R1 catatan 2: wadah role=status selalu ada di DOM; teks kosong saat tidak memuat, berisi label saat tampil', async () => {
    const w = mount(UiNavProgress, { props: { aktif: false } })
    const status = () => w.get('[data-ui="nav-progress-status"]')
    expect(status().attributes('role')).toBe('status')
    expect(status().text()).toBe('')
    await w.setProps({ aktif: true })
    vi.advanceTimersByTime(150)
    await w.vm.$nextTick()
    expect(status().text()).toBe('Memuat halaman')
    await w.setProps({ aktif: false })
    expect(status().text()).toBe('')
  })
})
