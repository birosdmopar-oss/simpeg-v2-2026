/** Pembuat `ApiError` tiruan untuk spec modul Disiplin (bentuk hasil `normalizeError` di `@/lib/axios`). Bukan spec. */
import type { ApiError } from '@/lib/axios'

export function galatApi(status: number, body: { message?: string; code?: string; errors?: Record<string, unknown> } = {}): ApiError {
  return {
    status,
    message: body.message ?? `HTTP ${status}`,
    errors: (body.errors as Record<string, string[]> | undefined) ?? null,
    isNetworkError: false,
    original: { response: { status, data: { status: 'error', ...body } } } as unknown as ApiError['original'],
  }
}
