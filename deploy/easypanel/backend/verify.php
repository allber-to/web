<?php

// Sem PHPUnit e sem conexão ao banco: falha explicitamente mesmo com assertions desligadas.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo "PASS build: {$message}\n";
}

function executableSource(string $source): string
{
    $tokens = array_filter(token_get_all('<?php ' . $source),
        fn ($token) => ! is_array($token) || ! in_array($token[0], [T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true));
    return implode('', array_map(fn ($token) => is_array($token) ? $token[1] : $token, $tokens));
}

function methodSource(string $class, string $method): string
{
    $reflection = new ReflectionMethod($class, $method);
    return executableSource(implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1,
        $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

try {
    check(ini_get('opcache.jit') === 'off', 'JIT desligado por padrão no CLI');
    check(ini_get('opcache.enable') === '1', 'OPcache preservado');
    check(class_exists(App\PaymentDrivers\PagarmePaymentDriver::class), 'driver Pagar.me carregável');
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    check(isset($kernel->all()['pagarme:ensure-gateway']), 'pagarme:ensure-gateway registrado no Artisan');
    $gateway = new App\Models\Gateway();
    $gateway->id = 9001;
    check(! empty($gateway->getMethods()), 'gateway 9001 tem métodos');
    check(str_contains(methodSource(App\Console\Kernel::class, 'schedule'),
        "\$schedule->command('pagarme:reconcile')->hourly()->withoutOverlapping(50)->name('pagarme-reconcile')->onOneServer();"),
        'pagarme:reconcile horário no agendador');
    $autoBill = methodSource(App\Services\Invoice\InvoiceService::class, 'autoBill');
    $lockedBody = executableSource(<<<'PHP'
public function autoBill()
{
    try {
        InvoiceLock::run($this->invoice->company_id, $this->invoice->id, function () {
            $this->invoice->refresh();
            (new AutoBillInvoice($this->invoice, $this->invoice->company->db))->run();
        }, waitSeconds: 0);
PHP);
    check(str_starts_with($autoBill, $lockedBody), 'autoBill trava antes de atualizar e calcular');
    $class = App\Services\Payment\PaymentApplicationDateResolver::class;
    $native = app($class);
    foreach (['resolve' => ['?App\\Models\\Paymentable', 'string'], 'resolveTimestamp' => ['mixed', 'string']] as $name => $types) {
        $method = new ReflectionMethod($native, $name);
        check($method->isPublic() && ! $method->isStatic() && ! $method->isFinal()
            && array_map(fn ($parameter) => (string) $parameter->getType(), $method->getParameters()) === $types
            && $method->getNumberOfRequiredParameters() === 2 && (string) $method->getReturnType() === '?string',
            "PaymentApplicationDateResolver::{$name} compatível");
    }
    app()->instance($class, $native);
    $restore = App\PaymentDrivers\Pagarme\ApplicationDateResolver::install();
    $pivot = new App\Models\Paymentable();
    $pivot->setRawAttributes(['created_at' => '2026-11-29 00:40:00'], true);
    check(app($class) instanceof App\PaymentDrivers\Pagarme\ApplicationDateResolver
        && app($class)->resolve($pivot, 'America/Sao_Paulo') === '2026-11-28', 'contorno resolvido por app() preserva data');
    $restore();
    check(app($class) === $native, 'resolvedor original restaurado');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL build: ' . get_class($error) . ': ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
