<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Commande « une boutique à la fois » :
 *   - la boutique fixe ses frais de livraison et décrit où la trouver ;
 *   - le client choisit livraison ou retrait, puis paiement complet en ligne
 *     ou paiement à la livraison (seuls les frais de livraison en ligne) ;
 *   - des frais de service (4 %) s'ajoutent au montant payé en ligne et
 *     restent à la plateforme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->unsignedInteger('delivery_fee')->default(0)->after('phone');
            $table->string('address')->nullable()->after('district');
            $table->string('maps_url', 500)->nullable()->after('address');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('shop_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            // delivery | pickup
            $table->string('fulfillment')->default('delivery')->after('delivery_address');
            // online (tout en ligne) | cod (frais de livraison en ligne, articles en main propre)
            $table->string('payment_mode')->default('online')->after('payment_method');

            $table->unsignedBigInteger('subtotal')->default(0)->after('total_price');
            $table->unsignedBigInteger('delivery_fee')->default(0)->after('subtotal');
            $table->unsignedBigInteger('service_fee')->default(0)->after('delivery_fee');
            $table->unsignedBigInteger('amount_online')->default(0)->after('service_fee');
            $table->unsignedBigInteger('cash_due')->default(0)->after('amount_online');

            $table->timestamp('vendor_notified_at')->nullable()->after('paid_at');
            $table->timestamp('refund_notice_at')->nullable()->after('client_confirmed_at');
            $table->timestamp('auto_confirmed_at')->nullable()->after('refund_notice_at');
        });

        // Anciennes commandes : tout était payé en ligne, sans frais de service.
        DB::table('orders')->update([
            'subtotal' => DB::raw('ROUND(total_price)'),
        ]);
        DB::table('orders')
            ->where('is_paid', true)
            ->where('payment_method', '!=', 'cod')
            ->update(['amount_online' => DB::raw('ROUND(total_price)')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shop_id');
            $table->dropColumn([
                'fulfillment', 'payment_mode', 'subtotal', 'delivery_fee', 'service_fee',
                'amount_online', 'cash_due', 'vendor_notified_at', 'refund_notice_at', 'auto_confirmed_at',
            ]);
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['delivery_fee', 'address', 'maps_url']);
        });
    }
};
