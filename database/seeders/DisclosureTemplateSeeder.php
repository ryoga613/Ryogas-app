<?php

namespace Database\Seeders;

use App\Models\DisclosureTemplate;
use Illuminate\Database\Seeder;

/**
 * 重説（重要事項説明書）のひな形。全社共通で、本番でも流す。
 * 何回流しても1行のまま（名前が同じものがあれば作らない）
 */
class DisclosureTemplateSeeder extends Seeder
{
    public function run(): void
    {
        DisclosureTemplate::query()->firstOrCreate(
            ['name' => '標準の賃貸重説'],
            [
                'view_name' => 'disclosures.standard',
                // 書類に入れる項目と、その値をどこから取るか（from）
                'fields' => [
                    ['key' => 'address', 'label' => '所在地', 'from' => 'property.address'],
                    ['key' => 'room_number', 'label' => '部屋番号', 'from' => 'property.room_number'],
                    ['key' => 'layout', 'label' => '間取り', 'from' => 'property.layout'],
                    ['key' => 'area_sqm', 'label' => '面積', 'from' => 'property.area_sqm'],
                    ['key' => 'rent', 'label' => '賃料', 'from' => 'property.rent'],
                    ['key' => 'common_fee', 'label' => '共益費', 'from' => 'property.common_fee'],
                    ['key' => 'deposit', 'label' => '敷金', 'from' => 'property.deposit'],
                    ['key' => 'key_money', 'label' => '礼金', 'from' => 'property.key_money'],
                ],
                'is_active' => true,
            ],
        );
    }
}
