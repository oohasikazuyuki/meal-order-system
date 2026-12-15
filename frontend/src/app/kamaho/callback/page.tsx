'use client'

import { Suspense, useEffect, useRef, useState } from 'react'
import Link from 'next/link'
import { useRouter, useSearchParams } from 'next/navigation'
import { completeKamahoLink, completeKamahoLogin } from '../../_lib/api/client'
import { saveAuth } from '../../_lib/auth'
import { takeKamahoState } from '../../_lib/kamahoOAuth'

const messageOf = (e: unknown, fallback: string) =>
  (e as { response?: { data?: { message?: string } } })?.response?.data?.message || fallback

/**
 * 食数管理システムから戻ってくるところ。
 * ログイン画面から来たならログインし、マスタ画面から来たなら連携を終える（どちらかは控えた state で決まる）。
 */
function KamahoCallback() {
  const params = useSearchParams()
  const router = useRouter()
  const [status, setStatus] = useState<'working' | 'done' | 'failed'>('working')
  const [message, setMessage] = useState<string | null>(null)
  const [backTo, setBackTo] = useState<{ href: string; label: string }>({ href: '/login', label: 'ログイン画面に戻る' })
  // 開発モードの二重実行でコードを2回送らない（コードは1回しか使えない）
  const sent = useRef(false)

  useEffect(() => {
    if (sent.current) return
    sent.current = true

    const error = params?.get('error')
    const code = params?.get('code')
    const state = params?.get('state')
    const saved = takeKamahoState(state)
    if (!saved) {
      setStatus('failed')
      setMessage('手続きの期限が切れたか、別の画面で始めたものです。もう一度ボタンからやり直してください。')
      return
    }
    if (saved.mode === 'link') setBackTo({ href: '/master', label: '部屋・ブロック・仕入先に戻る' })
    if (error || !code || !state) {
      setStatus('failed')
      const description = params?.get('error_description')
      setMessage(
        description ?? (error === 'access_denied' ? '連携を許可しませんでした。' : '手続きが正しくありません。もう一度お試しください。'),
      )
      return
    }

    if (saved.mode === 'login') {
      completeKamahoLogin(code, state)
        .then((res) => {
          saveAuth(res.data.token, res.data.user)
          router.replace(saved.redirect)
        })
        .catch((e) => {
          setStatus('failed')
          setMessage(messageOf(e, '食数管理システムでログインできませんでした。'))
        })
      return
    }
    completeKamahoLink(code, state)
      .then(() => setStatus('done'))
      .catch((e) => {
        setStatus('failed')
        setMessage(messageOf(e, '食数管理システムとの連携に失敗しました。'))
      })
  }, [params, router])

  return (
    <section className="sheet" style={{ maxWidth: 560, margin: '2rem auto' }}>
      <div className="sheet__head sheet__head--quiet">
        <h2>食数管理システム</h2>
      </div>
      <div className="sheet__body">
        {status === 'working' && <p>手続きしています…</p>}
        {status === 'done' && <p className="notice notice--ok">連携しました。食数は食数管理システムから取り込まれます。</p>}
        {status === 'failed' && <p className="notice notice--error" role="alert">{message}</p>}
        {status !== 'working' && (
          <p>
            <Link href={backTo.href}>{backTo.label}</Link>
          </p>
        )}
      </div>
    </section>
  )
}

export default function KamahoCallbackPage() {
  return (
    <Suspense fallback={null}>
      <KamahoCallback />
    </Suspense>
  )
}
