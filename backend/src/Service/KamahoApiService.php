<?php
namespace App\Service;

use Cake\Log\Log;

/**
 * kamaho-shokusu.jp とのセッションベースAPI連携サービス
 *
 * 認証フロー:
 *   1. GET /MUserInfo/login でCSRFトークン取得
 *   2. POST /MUserInfo/login でセッション確立
 *   3. 以降のリクエストでCookieとCSRFトークンを引き継ぐ
 *
 * 実際のAPIレスポンス形式:
 *   GET /TReservationInfo/getAllRoomsMealCounts
 *     → {"ok":true,"data":{"result":[{"date":"YYYY-MM-DD","morning":N,"lunch":N,"dinner":N,"bento":N,"total":N}]}}
 *
 *   GET /TReservationInfo/exportJson?from=YYYY-MM-DD&to=YYYY-MM-DD（職員・管理者のみ）
 *     → {"ok":true,"data":{"rooms":{"部屋名":{"YYYY-MM-DD":{"朝":N,"昼":N,"夜":N,"弁当":N}}}}}
 *     kamaho の月次エクスポートと同じ数え方（予約行の部屋で数え、今日+14日以内は i_change_flag、それより先は eat_flag）。
 *     食べる人がいない部屋・日は含まれない。
 *
 *   GET /MRoomInfo/?limit=100
 *     → HTML ページ（部屋一覧。ページ送りがあるので件数を広げて1ページで取る）
 */
class KamahoApiService
{
    private string $baseUrl;
    private string $loginAccount;
    private string $loginPassword;

    private mixed $ch = null;
    private string $cookieFile;
    private bool $loggedIn = false;

    /** キャッシュ: kamaho roomId => roomName */
    private ?array $roomsCache = null;

    public function __construct()
    {
        $this->baseUrl       = rtrim((string)(getenv('KAMAHO_BASE_URL') ?: 'https://kamaho-shokusu.jp'), '/');
        $this->loginAccount  = (string)(getenv('KAMAHO_LOGIN_ACCOUNT') ?: '');
        $this->loginPassword = (string)(getenv('KAMAHO_LOGIN_PASSWORD') ?: '');
        $this->cookieFile    = sys_get_temp_dir() . '/kamaho_cookie_' . getmypid() . '.txt';
    }

    /**
     * kamaho 上の全部屋を返す
     *
     * @return array<int, string> kamaho roomId => 部屋名
     */
    public function getRooms(): array
    {
        if ($this->roomsCache !== null) {
            return $this->roomsCache;
        }

        $this->ensureLoggedIn();

        // 既定のページ件数（20件）を超える部屋を取りこぼさないよう広げる
        $html = $this->get($this->baseUrl . '/MRoomInfo/?limit=100');
        $rooms = $this->parseRoomsFromHtml($html);

        if (empty($rooms)) {
            // 「部屋1」のような仮の名前で部屋が増えないよう、読めなければ失敗にする
            throw new \RuntimeException('kamaho の部屋一覧を読み取れませんでした');
        }

        $this->roomsCache = $rooms;
        return $rooms;
    }

    /**
     * 後方互換: 全施設の日付×食事種別の食数を取得する
     * ※ 実際のAPIは部屋別データを返さないため、部屋名 => [] のマップを返す
     *
     * @return array<string, array> 部屋名 => 空配列
     */
    public function getAllRoomsMealCounts(): array
    {
        $rooms = $this->getRooms();
        $result = [];
        foreach ($rooms as $roomName) {
            $result[$roomName] = [];
        }
        return $result;
    }

    /**
     * 期間の部屋名別・食事種別別食数を返す（1回の問い合わせ）
     *
     * @param string $from YYYY-MM-DD
     * @param string $to   YYYY-MM-DD（含む）
     * @return array<string, array<string, array<int, int>>> 日付 => 部屋名 => [meal_type => count]
     *   meal_type: 1=朝食, 2=昼食, 3=夕食, 4=弁当。食べる人がいない日・部屋はキーごと無い。
     * @throws \RuntimeException 取得できなかったとき（0 と取り違えないよう例外にする）
     */
    public function getMealCountsByRoomForRange(string $from, string $to): array
    {
        $this->ensureLoggedIn();

        $url  = $this->baseUrl . '/TReservationInfo/exportJson?' . http_build_query(['from' => $from, 'to' => $to]);
        $json = json_decode($this->get($url), true);
        if (!is_array($json) || empty($json['ok'])) {
            Log::error("KamahoApiService: exportJson failed for $from..$to");
            throw new \RuntimeException('kamaho から食数を取得できませんでした');
        }

        return self::parseExportRooms($json['data']['rooms'] ?? []);
    }

    /**
     * exportJson の rooms（部屋名 => 日付 => 食事名 => 人数）を 日付 => 部屋名 => [meal_type => 人数] に組み替える
     *
     * @return array<string, array<string, array<int, int>>>
     */
    public static function parseExportRooms(array $rooms): array
    {
        // kamaho の MealType::LABEL_SHORT_NIGHT
        $labels = [1 => '朝', 2 => '昼', 3 => '夜', 4 => '弁当'];
        $result = [];
        foreach ($rooms as $roomName => $dates) {
            foreach ((array)$dates as $date => $counts) {
                foreach ($labels as $mealType => $label) {
                    $result[$date][(string)$roomName][$mealType] = (int)($counts[$label] ?? 0);
                }
            }
        }
        return $result;
    }

    /**
     * 全施設の食数を日付で集計して返す
     * getAllRoomsMealCounts エンドポイントを使用（data.result 形式）
     *
     * @param string $date YYYY-MM-DD
     * kamaho 側は管理者だけが使える。
     *
     * @return array<int, int> meal_type => count (1=朝食, 2=昼食, 3=夕食, 4=弁当)
     * @throws \RuntimeException 取得できなかったとき
     */
    public function getMealCountsByDate(string $date): array
    {
        $this->ensureLoggedIn();

        // 期間を渡さないと kamaho の既定（前月初〜翌月末）になり、範囲外の日は0になる
        $url  = $this->baseUrl . '/TReservationInfo/getAllRoomsMealCounts?' . http_build_query(['from' => $date, 'to' => $date]);
        $body = $this->get($url);

        $json = json_decode($body, true);
        // 権限が無い（kamaho の管理者でない）ときも ok=false になる。0 と取り違えないよう例外にする
        if (!is_array($json) || empty($json['ok'])) {
            Log::error('kamaho getMealCountsByDate failed: ' . (is_array($json) ? ($json['message'] ?? '') : substr($body, 0, 200)));
            throw new \RuntimeException('kamaho から全施設の食数を取得できませんでした（連携アカウントが kamaho の管理者か確認してください）');
        }

        // レスポンス形式: {"ok":true,"data":{"result":[{"date":"...","morning":N,"lunch":N,"dinner":N,"bento":N}]}}
        $results = $json['data']['result'] ?? [];
        foreach ($results as $row) {
            if (($row['date'] ?? '') === $date) {
                return [
                    1 => (int)($row['morning'] ?? 0),
                    2 => (int)($row['lunch']   ?? 0),
                    3 => (int)($row['dinner']  ?? 0),
                    4 => (int)($row['bento']   ?? 0),
                ];
            }
        }

        // 当日データなし
        return [1 => 0, 2 => 0, 3 => 0, 4 => 0];
    }

    // -------------------------------------------------------
    // private helpers
    // -------------------------------------------------------

    private function ensureLoggedIn(): void
    {
        if ($this->loggedIn) {
            return;
        }
        $this->login();
    }

    private function login(): void
    {
        if (empty($this->loginAccount) || empty($this->loginPassword)) {
            throw new \RuntimeException(
                'KAMAHO_LOGIN_ACCOUNT / KAMAHO_LOGIN_PASSWORD が .env に設定されていません'
            );
        }

        $loginPageUrl = $this->baseUrl . '/MUserInfo/login';

        // 1. ログインページ取得 → CSRF トークン抽出
        $html = $this->get($loginPageUrl);
        if (empty(trim($html))) {
            throw new \RuntimeException(
                'kamaho ログインページの取得に失敗しました。' .
                'KAMAHO_BASE_URL (' . $this->baseUrl . ') を確認してください。'
            );
        }

        $csrfToken = $this->extractCsrfToken($html);

        // 2. ログイン POST
        $postData = http_build_query([
            '_csrfToken'      => $csrfToken,
            'c_login_account' => $this->loginAccount,
            'c_login_passwd'  => $this->loginPassword,
        ]);

        $responseBody = $this->post($loginPageUrl, $postData, $csrfToken);

        // ログインページが返ってきた場合は認証失敗
        if (
            str_contains($responseBody, 'c_login_account') &&
            str_contains($responseBody, 'name="_csrfToken"')
        ) {
            throw new \RuntimeException(
                'kamaho ログインに失敗しました。' .
                'アカウント名またはパスワードが正しくありません。'
            );
        }

        $this->loggedIn = true;
        Log::info('KamahoApiService: login succeeded for account=' . $this->loginAccount);
    }

    /**
     * MRoomInfo HTML から kamaho roomId => 部屋名 マップを生成する
     *
     * @return array<int, string>
     */
    private function parseRoomsFromHtml(string $html): array
    {
        $rooms = [];

        // <tr> 内のセルから ID と名前を抽出（テーブル行: 番号 | 部屋名 | ソート順）
        // 典型的なパターン: <td>1</td><td>ナザレの家</td><td>1</td>
        if (preg_match_all('/<tr[^>]*>(.*?)<\/tr>/s', $html, $rowMatches)) {
            foreach ($rowMatches[1] as $row) {
                preg_match_all('/<td[^>]*>(.*?)<\/td>/s', $row, $tdMatches);
                $cells = array_map('strip_tags', $tdMatches[1] ?? []);
                $cells = array_map('trim', $cells);
                $cells = array_values(array_filter($cells, fn($c) => $c !== ''));

                // 期待パターン: [id, 部屋名, sort_order] または [id, 部屋名]
                if (count($cells) >= 2 && ctype_digit($cells[0]) && !empty($cells[1])) {
                    $id   = (int)$cells[0];
                    $name = $cells[1];
                    // 数字のみの名前を除外（ヘッダー行など）
                    if ($id > 0 && !ctype_digit($name)) {
                        $rooms[$id] = $name;
                    }
                }
            }
        }

        return $rooms;
    }

    private function extractCsrfToken(string $html): string
    {
        // <input type="hidden" name="_csrfToken" value="...">
        if (preg_match('/<input[^>]+name=["\']_csrfToken["\'][^>]+value=["\']([^"\']+)["\']/', $html, $m)) {
            return $m[1];
        }
        // 属性順が逆の場合
        if (preg_match('/<input[^>]+value=["\']([^"\']+)["\'][^>]+name=["\']_csrfToken["\']/', $html, $m)) {
            return $m[1];
        }
        // <meta name="csrfToken" content="...">
        if (preg_match('/<meta[^>]+name=["\']csrfToken["\'][^>]+content=["\']([^"\']+)["\']/', $html, $m)) {
            return $m[1];
        }

        Log::error('KamahoApiService: CSRF token not found. HTML preview: ' . substr($html, 0, 300));
        throw new \RuntimeException(
            'kamaho ログインページから CSRF トークンを取得できませんでした。' .
            'ページの構造が変更された可能性があります。'
        );
    }

    private function initCurl(): void
    {
        if ($this->ch !== null) {
            return;
        }
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; MealOrderSystem/1.0)',
        ]);
    }

    private function get(string $url): string
    {
        $this->initCurl();
        curl_setopt_array($this->ch, [
            CURLOPT_URL        => $url,
            CURLOPT_HTTPGET    => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json, text/html, */*',
            ],
        ]);
        $body = curl_exec($this->ch);
        $this->checkCurlError($url);
        return (string)$body;
    }

    private function post(string $url, string $postData, string $csrfToken): string
    {
        $this->initCurl();
        curl_setopt_array($this->ch, [
            CURLOPT_URL        => $url,
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'X-CSRF-Token: ' . $csrfToken,
                'Accept: application/json, text/html, */*',
            ],
        ]);
        $body = curl_exec($this->ch);
        $this->checkCurlError($url);
        return (string)$body;
    }

    private function checkCurlError(string $url): void
    {
        $errno = curl_errno($this->ch);
        if ($errno !== 0) {
            $error = curl_error($this->ch);
            Log::error(sprintf('KamahoApiService: curl error %d for %s: %s', $errno, $url, $error));
            throw new \RuntimeException(
                sprintf('kamaho への接続に失敗しました (curl error %d): %s', $errno, $error)
            );
        }

        $httpCode = curl_getinfo($this->ch, CURLINFO_HTTP_CODE);
        if ($httpCode >= 500) {
            Log::error(sprintf('KamahoApiService: HTTP %d for %s', $httpCode, $url));
            throw new \RuntimeException(
                sprintf('kamaho サーバーエラー (HTTP %d)', $httpCode)
            );
        }
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }
}
