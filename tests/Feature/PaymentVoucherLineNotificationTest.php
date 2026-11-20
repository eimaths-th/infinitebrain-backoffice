<?php

namespace Tests\Feature;

use App\Models\PaymentVoucher;
use App\Services\LineMessagingService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentVoucherLineNotificationTest extends TestCase
{
    private const LINE_PUSH_URL = 'https://api.line.me/v2/bot/message/push';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.line_messaging.channel_access_token_finance' => 'test-finance-token',
            'services.line_messaging.reviewer_group_id' => 'test-reviewer-group',
        ]);

        Http::fake([
            self::LINE_PUSH_URL => Http::response([], 200),
        ]);
    }

    public static function NetAmountCases(): array
    {
        return [
            'withholding tax only' => [
                [
                    'total_amount' => '4400.00',
                    'total_deduction_amount' => '0.00',
                    'withholding_tax_amount' => '204.19',
                    'net_amount' => '4195.81',
                ],
                '4,195.81',
                '4,400.00',
            ],
            'deduction and withholding tax' => [
                [
                    'total_amount' => '10000.00',
                    'total_deduction_amount' => '500.00',
                    'withholding_tax_amount' => '300.00',
                    'net_amount' => '9200.00',
                ],
                '9,200.00',
                '10,000.00',
            ],
        ];
    }

    /**
     * @test
     * @dataProvider NetAmountCases
     */
    public function NotificationDisplaysNetAmount(
        array $voucher_amounts,
        string $expected_net_amount_text,
        string $unexpected_total_amount_text
    ): void {
        $payment_voucher = new PaymentVoucher(array_merge([
            'voucher_no' => 'EiRP20260902',
            'pay_to' => 'Test Payee',
            'status' => PaymentVoucher::STATUS_PENDING,
            'created_by_name' => 'Test User',
        ], $voucher_amounts));
        $payment_voucher->id = 742;

        $is_sent = (new LineMessagingService())->SendPaymentVoucherNotification(
            $payment_voucher,
            PaymentVoucher::STATUS_PENDING
        );

        $this->assertTrue($is_sent);

        $line_requests = Http::recorded(
            fn (Request $line_request) => $line_request->url() === self::LINE_PUSH_URL
        );
        $this->assertCount(1, $line_requests);

        [$line_request] = $line_requests->first();
        $message_text = $line_request['messages'][0]['text'];

        $this->assertStringContainsString($expected_net_amount_text, $message_text);
        $this->assertStringNotContainsString($unexpected_total_amount_text, $message_text);
    }
}
