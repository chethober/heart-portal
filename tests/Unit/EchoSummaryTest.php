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
