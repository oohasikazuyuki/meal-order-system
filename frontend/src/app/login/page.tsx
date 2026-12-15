'use client'

import { useState, useEffect, Suspense } from 'react'
import { useRouter, useSearchParams } from 'next/navigation'
import { login, startKamahoLogin } from '../_lib/api/client'
import { KAMAHO_LOGIN_ENABLED, rememberKamahoState } from '../_lib/kamahoOAuth'
import { saveAuth, isLoggedIn } from '../_lib/auth'

function LoginForm() {
  const router = useRouter()
  const searchParams = useSearchParams()
  const [loginId, setLoginId] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const [kamahoLoading, setKamahoLoading] = useState(false)

  useEffect(() => {
    if (isLoggedIn()) router.replace('/')
  }, [router])

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!loginId || !password) {
      setError('ログインIDとパスワードの両方を入力してください。')
      return
    }
    setLoading(true)
    setError(null)
    try {
      const res = await login(loginId, password)
      if (res.data.ok) {
        saveAuth(res.data.token, res.data.user)
        const redirect = searchParams?.get('redirect') || '/'
        router.push(redirect)
      }
    } catch {
      setError('ログインIDかパスワードが違います。入力し直してください。')
    } finally {
      setLoading(false)
    }
  }

  // 食数管理システムのログイン画面へ移る。ログイン済みならそのまま戻ってくる
  const handleKamahoLogin = async () => {
    setKamahoLoading(true)
    setError(null)
    try {
      const res = await startKamahoLogin()
      rememberKamahoState(res.data.state, 'login', searchParams?.get('redirect') || '/')
      window.location.assign(res.data.url)
    } catch {
      setError('食数管理システムでのログインを始められませんでした。')
      setKamahoLoading(false)
    }
  }

  return (
    <div
      style={{
        minHeight: '100vh',
        display: 'grid',
        gridTemplateColumns: 'minmax(0, 1fr)',
        placeItems: 'center',
        background: 'var(--ink)',
        padding: '1.5rem',
      }}
    >
      <div style={{ width: '100%', maxWidth: 380 }}>
        <div style={{ color: 'var(--on-ink)', marginBottom: '1.2rem' }}>
          <h1 style={{ fontSize: 'var(--fs-xl)', letterSpacing: '0.06em' }}>食数発注システム</h1>
          <p style={{ margin: '0.15rem 0 0', fontSize: 'var(--fs-sm)', color: 'rgba(242,245,243,0.6)' }}>
            厨房と事務で使う、日々の食数と発注の記録
          </p>
        </div>

        <form
          onSubmit={handleSubmit}
          style={{
            background: 'var(--paper)',
            border: '1px solid var(--rule)',
            borderRadius: 'var(--r)',
            padding: '1.2rem',
          }}
        >
          {error && (
            <p className="notice notice--error" role="alert">
              {error}
            </p>
          )}

          {KAMAHO_LOGIN_ENABLED && (
            <>
              <button
                type="button"
                className="btn btn--primary"
                onClick={handleKamahoLogin}
                disabled={kamahoLoading || loading}
                style={{ width: '100%', justifyContent: 'center', padding: '0.6rem' }}
              >
                {kamahoLoading ? '移動しています' : '食数管理システムでログイン'}
              </button>
              <p className="muted" style={{ margin: '0.4rem 0 1rem', fontSize: 'var(--fs-sm)' }}>
                食数管理システムと同じIDとパスワードで入れます。
              </p>

              <p className="muted" style={{ margin: '0 0 0.6rem', fontSize: 'var(--fs-sm)', borderTop: '1px solid var(--rule)', paddingTop: '0.8rem' }}>
                発注システム専用のIDで入る
              </p>
            </>
          )}

          <label className="field">
            <span>ログインID</span>
            <input
              className="input"
              type="text"
              value={loginId}
              onChange={(e) => setLoginId(e.target.value)}
              autoComplete="username"
            />
          </label>

          <label className="field">
            <span>パスワード</span>
            <input
              className="input"
              type="password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              autoComplete="current-password"
            />
          </label>

          <button
            type="submit"
            className={KAMAHO_LOGIN_ENABLED ? 'btn' : 'btn btn--primary'}
            disabled={loading || kamahoLoading}
            style={{ width: '100%', justifyContent: 'center', padding: '0.5rem' }}
          >
            {loading ? 'ログインしています' : 'ログイン'}
          </button>
        </form>
      </div>
    </div>
  )
}

export default function LoginPage() {
  return (
    <Suspense fallback={null}>
      <LoginForm />
    </Suspense>
  )
}
