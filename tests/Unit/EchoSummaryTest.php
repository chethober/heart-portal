<?php

use App\Support\EchoSummary;

test('echo summary bullets collapse onto one flowing line', function () {
    expect(EchoSummary::inline("• Moderate LV enlargement\n• EF: 35%\n• There is no RWMA"))
        ->toBe('• Moderate LV enlargement • EF: 35% • There is no RWMA')
        ->and(EchoSummary::inline("  • Normal study  \n"))
        ->toBe('• Normal study')
        ->and(EchoSummary::inline(null))
        ->toBe('')
        ->and(EchoSummary::inline('   '))
        ->toBe('');
});

test('echo summary keeps valve abbreviation prefixes on one flowing line', function () {
    expect(EchoSummary::inline("• MV: Mild MS, Moderate MR\n• AV: Mild AR\n• TV: Moderate TR\n• PV: Mild PR"))
        ->toBe('• MV: Mild MS, Moderate MR • AV: Mild AR • TV: Moderate TR • PV: Mild PR')
        ->and(EchoSummary::inline('• MV: Mild MS, Moderate MR; AV: Mild AR; TV: Moderate TR; PV: Mild PR'))
        ->toBe('• MV: Mild MS, Moderate MR; AV: Mild AR; TV: Moderate TR; PV: Mild PR');
});
