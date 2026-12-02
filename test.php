final class PaymentWebhookController
{
    public function __invoke(Request $request): Response
    {
        $order = Order::find($request->input('object.metadata.order_id'));

        DB::transaction(function () use ($order, $request) {
            $order->update([
                'status' => 'paid',
                'paid_amount' => (float) $request->input('object.amount.value'),
            ]);

            Warehouse::ship($order); // HTTP-запрос к API склада
            event(new OrderPaid($order)); // письмо покупателю
        });

        return response()->noContent();
    }
}