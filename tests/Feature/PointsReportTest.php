<?php

namespace Tests\Feature;

use App\Models\{Admin, Core, User};
use Tests\TestCase;
use ZipArchive;

class PointsReportTest extends TestCase
{
    public function test_report_requires_admin_login(): void
    {
        $this->get(route('admin.points.download'))->assertRedirect('/');
    }

    public function test_download_contains_every_listed_member_and_core_balance(): void
    {
        $response = $this->actingAs(new Admin(), 'admin')->get(route('admin.points.download'));
        $response->assertOk()->assertDownload('points-report-'.now()->format('Y-m-d').'.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        try {
            $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $this->assertNotFalse(simplexml_load_string($zip->getFromIndex($i)));
            }
            foreach ([1 => User::where('type', 1), 2 => Core::query()] as $id => $query) {
                $sheet = simplexml_load_string($zip->getFromName("xl/worksheets/sheet$id.xml"));
                $expected = $query->where('status', '!=', 3)->pluck('points', 'id')->map(fn ($n) => (int) $n)->sortKeys()->all();
                $actual = [];
                $this->assertCount(count($expected) + 2, $sheet->sheetData->row);
                foreach ($sheet->sheetData->row as $row) {
                    if ((int) $row['r'] > 2) {
                        $actual[(int) $row->c[0]->v] = (int) $row->c[count($row->c) - 1]->v;
                    }
                }
                ksort($actual);
                $this->assertSame($expected, $actual);
            }
        } finally {
            if ($zip->numFiles) {
                $zip->close();
            }
            unlink($path);
        }
    }
}
