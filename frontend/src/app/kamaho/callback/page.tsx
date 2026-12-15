'use client'

import { Suspense, useEffect, useRef, useState } from 'react'
import Link from 'next/link'
import { useSearchParams } from 'next/navigation'
import { completeKamahoLink } from '../../_lib/api/client'

/** 食数管理システムの許可画面から戻ってくるところ。code と state を渡して連携を終える */
function KamahoCallback() {
  const params = useSearchParams()
  const [status, setStatus] = useState<'working' | 'done' | 'failed'>('working')
  const [message, setMessage] = useState<string | null>(null)
  // 開発モードの二重実行でコードを2回送らない（コードは1回しか使えない）
  const sent = useRef(false)

  useEffect(() => {
    if (sent.current) return
    sent.current = true

    const error = params?.get('error')
    const code = params?.get('code')
    const state = params?.get('state')
    if (error || !code || !state) {
      setStatus('failed')
      setMessage(error === 'access_denied' ? '連携を許可しませんでした。' : '連携の手続きが正しくありません。もう一度お試しください。')
      return
    }
    completeKamahoLink(code, state)
      .then(() => setStatus('done'))
      .catch((e) => {
        setStatus('failed')
        const maybe = e as { response?: { data?: { message?: string } } }
        setMessage(maybe?.response?.data?.message || '食数管理システムとの連携に失敗しました。')
      })
  }, [params])

  return (
    <section className="sheet">
      <div className="sheet__head sheet__head--quiet">
        <h2>食数管理システムとの連携</h2>
      </div>
      <div className="sheet__body">
        {status === 'working' && <p>連携しています…</p>}
        {status === 'done' && <p className="notice notice--ok">連携しました。食数は食数管理システムから取り込まれます。</p>}
        {status === 'failed' && <p className="notice notice--error" role="alert">{message}</p>}
        {status !== 'working' && (
          <p>
            <Link href="/master">部屋・ブロック・仕入先に戻る</Link>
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
