/**
 * 食数管理システムの画面へ移る前に、state をこのタブに控えておく。
 * 戻ってきたときに同じ state か確かめ、他人が始めた手続きで（その人として）ログインさせられるのを防ぐ。
 */
const KEY = 'kamaho_oauth'

/** 食数管理システムのアカウントでのログイン・連携を使うか（kamaho 側の許可画面と食数 API が入ってから true にする） */
export const KAMAHO_LOGIN_ENABLED = process.env.NEXT_PUBLIC_KAMAHO_LOGIN_ENABLED === 'true'

export type KamahoOAuthMode = 'login' | 'link'

export function rememberKamahoState(state: string, mode: KamahoOAuthMode, redirect = '/'): void {
  sessionStorage.setItem(KEY, JSON.stringify({ state, mode, redirect }))
}

/** 控えた state を取り出して消す（1回だけ使える）。無い・合わないときは null */
export function takeKamahoState(state: string | null | undefined): { mode: KamahoOAuthMode; redirect: string } | null {
  const raw = sessionStorage.getItem(KEY)
  sessionStorage.removeItem(KEY)
  if (!raw || !state) return null
  try {
    const saved = JSON.parse(raw) as { state?: string; mode?: KamahoOAuthMode; redirect?: string }
    if (saved.state !== state || (saved.mode !== 'login' && saved.mode !== 'link')) return null
    // 戻り先はこのサイトの中だけ
    const redirect = saved.redirect?.startsWith('/') && !saved.redirect.startsWith('//') ? saved.redirect : '/'
    return { mode: saved.mode, redirect }
  } catch {
    return null
  }
}
