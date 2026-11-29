<?php

namespace Tests\Unit;

use App\Services\CharacterData\KanjidicMeanings;
use PHPUnit\Framework\TestCase;

class KanjidicMeaningsTest extends TestCase
{
    public function test_extrait_les_sens_anglais_des_seuls_kanji_du_jeu(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<kanjidic2>
<character><literal>日</literal><reading_meaning><rmgroup>
<reading r_type="ja_on">ニチ</reading>
<meaning>day</meaning><meaning>sun</meaning><meaning m_lang="fr">jour</meaning><meaning m_lang="es">día</meaning>
</rmgroup></reading_meaning></character>
<character><literal>月</literal><reading_meaning><rmgroup><meaning>moon</meaning></rmgroup></reading_meaning></character>
<character><literal>亜</literal><reading_meaning><rmgroup><meaning>Asia</meaning></rmgroup></reading_meaning></character>
<character><literal>〆</literal></character>
</kanjidic2>
XML;
        $path = tempnam(sys_get_temp_dir(), 'kd2');
        file_put_contents($path, $xml);

        $found = (new KanjidicMeanings)->extract($path, ['日', '月', '〆', '火']);
        unlink($path);

        $this->assertSame(['日' => ['day', 'sun'], '月' => ['moon']], $found);
    }
}
