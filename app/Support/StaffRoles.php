<?php

namespace App\Support;

/**
 * Satu sumber daftar role internal. Dipakai route middleware, policy, dan UI
 * agar penambahan role baru tidak meninggalkan 403 di beberapa tempat.
 */
class StaffRoles
{
    public const ALL = [
        'super-admin',
        'it-admin',
        'admin-procurement',
        'manajemen-purchasing',
        'finance-admin',
        'finance',
        'pic-purchasing',
        'logistik',
    ];

    /** Role yang hanya melihat & menyetujui request (tanpa modul lain). */
    public const APPROVER_ONLY = ['manajemen-purchasing','super-admin'];

    /**
     * Role operasional (semua kecuali approver-only): dipakai untuk akses
     * master data, modul dokumen, print, dan API pendukung.
     */
    public const OPERATIONAL = [
        'super-admin',
        'it-admin',
        'admin-procurement',
        'finance-admin',
        'finance',
        'pic-purchasing',
        'logistik',
    ];

    /** Nilai siap pakai untuk middleware Spatie: "role:a|b|c". */
    public static function middleware(): string
    {
        return 'role:' . implode('|', self::ALL);
    }

    public static function operationalMiddleware(): string
    {
        return 'role:' . implode('|', self::OPERATIONAL);
    }
}
