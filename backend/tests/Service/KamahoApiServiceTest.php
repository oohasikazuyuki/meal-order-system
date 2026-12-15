<?php
declare(strict_types=1);

namespace App\Test\Service;

use App\Service\KamahoApiService;
use PHPUnit\Framework\TestCase;

/**
 * kamaho の exportJson（部屋名 => 日付 => 食事名 => 人数）の組み替え
 */
class KamahoApiServiceTest extends TestCase
{
    public function testParseExportRoomsGroupsByDateThenRoom(): void
    {
        $rooms = [
            'ナザレの家' => [
                '2026-12-14' => ['朝' => 3, '昼' => 0, '夜' => 5, '弁当' => 1],
                '2026-12-15' => ['朝' => 2, '昼' => 2, '夜' => 2, '弁当' => 0],
            ],
            'ひかり' => [
                '2026-12-14' => ['朝' => 4, '夜' => 4],
            ],
        ];

        $result = KamahoApiService::parseExportRooms($rooms);

        $this->assertSame([1 => 3, 2 => 0, 3 => 5, 4 => 1], $result['2026-12-14']['ナザレの家']);
        // 無い食事は0（kamaho の「夜」が夕食=3）
        $this->assertSame([1 => 4, 2 => 0, 3 => 4, 4 => 0], $result['2026-12-14']['ひかり']);
        $this->assertSame([1 => 2, 2 => 2, 3 => 2, 4 => 0], $result['2026-12-15']['ナザレの家']);
        $this->assertArrayNotHasKey('ひかり', $result['2026-12-15']);
    }

    public function testParseExportRoomsEmpty(): void
    {
        $this->assertSame([], KamahoApiService::parseExportRooms([]));
    }
}
