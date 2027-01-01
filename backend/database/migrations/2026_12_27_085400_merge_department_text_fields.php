<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->text('short_description')->nullable()->change();
        });

        DB::table('departments')
            ->select(['id', 'short_description', 'description'])
            ->orderBy('id')
            ->get()
            ->each(function ($department): void {
                $settings = DB::table('department_settings')
                    ->where('department_id', $department->id)
                    ->first(['banner_text', 'about_text']);

                $shortDescription = $this->combineText(
                    $department->short_description,
                    $settings?->banner_text
                );
                $description = $this->preferredText(
                    $settings?->about_text,
                    $department->description
                );

                DB::table('departments')
                    ->where('id', $department->id)
                    ->update([
                        'short_description' => $shortDescription,
                        'description' => $description,
                    ]);
            });

        $columnsToDrop = array_values(array_filter(
            ['banner_text', 'about_text'],
            fn (string $column): bool => Schema::hasColumn('department_settings', $column)
        ));

        if ($columnsToDrop) {
            Schema::table('department_settings', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        $columnsToRestore = array_values(array_filter(
            ['banner_text', 'about_text'],
            fn (string $column): bool => ! Schema::hasColumn('department_settings', $column)
        ));

        if ($columnsToRestore) {
            Schema::table('department_settings', function (Blueprint $table) use ($columnsToRestore): void {
                foreach ($columnsToRestore as $column) {
                    $table->text($column)->nullable();
                }
            });

            DB::table('department_settings')
                ->join('departments', 'department_settings.department_id', '=', 'departments.id')
                ->update([
                    'department_settings.banner_text' => DB::raw('departments.short_description'),
                    'department_settings.about_text' => DB::raw('departments.description'),
                ]);
        }
    }

    private function combineText(?string $first, ?string $second): ?string
    {
        $first = trim((string) $first);
        $second = trim((string) $second);

        if ($first === '') {
            return $second === '' ? null : $second;
        }

        if ($second === '' || $first === $second) {
            return $first;
        }

        return $first . "\n\n" . $second;
    }

    private function preferredText(?string $preferred, ?string $fallback): ?string
    {
        $preferred = trim((string) $preferred);
        $fallback = trim((string) $fallback);

        return $preferred !== '' ? $preferred : ($fallback !== '' ? $fallback : null);
    }
};
