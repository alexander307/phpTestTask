final class PaymentWebhookController
{
    public function __invoke(Request $request): Response
    {
        // Исправлено: входные данные валидируются до обращения к БД.
        $validated = $request->validate([
            'object.metadata.order_id' => ['required', 'integer', 'min:1'],
            'object.amount.value' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
        ]);

        // Исправлено: сумма хранится как строка, чтобы не использовать неточное представление float.
        $paymentAmount = $validated['object']['amount']['value'];
        $shouldNotify = false;

        // Исправлено: заказ блокируется и обновляется в одной транзакции.
        DB::transaction(function () use (
            $validated,
            $paymentAmount,
            &$shouldNotify
        ) {
            $order = Order::whereKey(
                $validated['object']['metadata']['order_id']
            )->lockForUpdate()->firstOrFail();

            // Исправлено: повторный webhook не меняет заказ повторно.
            if ($order->status === 'paid') {
                return;
            }

            $order->update([
                'status' => 'paid',
                'paid_amount' => $paymentAmount,
            ]);

            $shouldNotify = true;
        });

        // Исправлено: внешние операции запускаются только после успешного commit транзакции.
        if ($shouldNotify) {
            DB::afterCommit(function () use ($validated, $paymentAmount) {
                $order = Order::findOrFail(
                    $validated['object']['metadata']['order_id']
                );

                Warehouse::ship($order);
                event(new OrderPaid($order));
            });
        }

        return response()->noContent();
    }
}