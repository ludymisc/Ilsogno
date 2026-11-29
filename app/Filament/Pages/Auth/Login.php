<?php

namespace App\Filament\Pages\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class Login extends BaseLogin
{
    protected const BRAND = 'ILSOGNO';
    protected const TAGLINE = 'KEMENANGAN DALAM KETENANGAN';
    protected const SIDE_IMAGE = 'images/login-side.jpg';

    public function getView(): string
    {
        return 'filament.pages.auth.login';
    }

    public function getHeading(): string | Htmlable
    {
        return 'Selamat Datang Kembali';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Masukkan kredensial akun Anda untuk mengakses panel manajemen.';
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->label('Alamat Email')
            ->placeholder('nama@ilsogno.id');
    }

    protected function getPasswordFormComponent(): Component
    {
        $component = parent::getPasswordFormComponent()
            ->label('Kata Sandi')
            ->placeholder('••••••••')
            ->hint(null);

        if (filament()->hasPasswordReset()) {
            $url = e(filament()->getRequestPasswordResetUrl());
            $component->helperText(new HtmlString(
                "<div class=\"ilsogno-forgot-wrap\"><a href=\"{$url}\" class=\"ilsogno-forgot\">Lupa kata sandi?</a></div>"
            ));
        }

        return $component;
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()
            ->label('Masuk ke Dashboard');
    }

    public function splitLayoutHtml(): string
    {
        $brand = e(self::BRAND);
        $tagline = e(self::TAGLINE);

        if (file_exists(public_path(self::SIDE_IMAGE))) {
            $media = '<div class="ilsogno-media"><img src="' . e(asset(self::SIDE_IMAGE)) . '" alt="' . $brand . '"></div>';
        } else {
            $media = <<<'SVG'
<div class="ilsogno-media">
    <svg viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" class="ilsogno-art">
        <defs>
            <linearGradient id="barAccent" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#93c5fd"/>
                <stop offset="100%" stop-color="#3b82f6"/>
            </linearGradient>
        </defs>
        <rect x="20" y="68" width="12" height="32" rx="4" fill="rgba(255,255,255,0.22)"/>
        <rect x="38" y="52" width="12" height="48" rx="4" fill="rgba(255,255,255,0.38)"/>
        <rect x="56" y="60" width="12" height="40" rx="4" fill="rgba(255,255,255,0.28)"/>
        <rect x="74" y="34" width="12" height="66" rx="4" fill="url(#barAccent)"/>
        <rect x="92" y="20" width="12" height="80" rx="4" fill="#ffffff"/>
    </svg>
</div>
SVG;
        }

        return <<<HTML
<style>
    /* --- LAYOUT SPLIT SCREEN DESKTOP --- */
    @media (min-width: 1024px) {
        body.fi-body {
            padding-left: 50% !important;
            background-color: #f8fafc !important;
        }
        .dark body.fi-body {
            background-color: #090d16 !important;
        }
        .ilsogno-side {
            display: flex !important;
        }
        .fi-simple-main .fi-logo {
            display: none !important;
        }
    }

    /* --- PANEL KIRI --- */
    .ilsogno-side {
        display: none;
        position: fixed;
        inset: 0 auto 0 0;
        width: 50%;
        z-index: 20;
        flex-direction: column;
        justify-content: center;
        padding: 3rem 4rem;
        background: radial-gradient(circle at 85% 15%, #1e40af 0%, #0f172a 55%, #070b14 100%);
        color: #ffffff;
        overflow: hidden;
    }

    /* Pola Grid Halus & Glow Dekoratif */
    .ilsogno-side::before {
        content: "";
        position: absolute;
        inset: 0;
        background-image:
            linear-gradient(to right, rgba(255, 255, 255, 0.04) 1px, transparent 1px),
            linear-gradient(to bottom, rgba(255, 255, 255, 0.04) 1px, transparent 1px);
        background-size: 44px 44px;
        mask-image: radial-gradient(ellipse at center, black 40%, transparent 85%);
        -webkit-mask-image: radial-gradient(ellipse at center, black 40%, transparent 85%);
        pointer-events: none;
    }

    .ilsogno-side::after {
        content: "";
        position: absolute;
        width: 420px;
        height: 420px;
        bottom: -140px;
        right: -120px;
        background: radial-gradient(circle, rgba(59, 130, 246, 0.25) 0%, transparent 70%);
        pointer-events: none;
    }

    .ilsogno-content {
        position: relative;
        z-index: 2;
        max-width: 520px;
        width: 100%;
        margin-inline: auto;
        text-align: center;
    }

    /* Judul & Tagline di Atas */
    .ilsogno-side h1 {
        font-size: 2.85rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        line-height: 1.1;
        margin: 0 0 0.45rem;
        color: #ffffff;
    }

    .ilsogno-tagline {
        font-size: 0.88rem;
        font-weight: 600;
        letter-spacing: 0.16em;
        text-transform: uppercase;
        color: #93c5fd;
        margin: 0 0 2.25rem;
    }

    /* Gambar / Logo Lebih Besar & Tanpa Border */
    .ilsogno-media {
        width: 100%;
        display: flex;
        justify-content: center;
        align-items: center;
    }

    .ilsogno-media img {
        max-width: 440px;
        max-height: 420px;
        width: 100%;
        height: auto;
        object-fit: contain;
        display: block;
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
    }

    .ilsogno-media .ilsogno-art {
        width: 240px;
        height: 240px;
        border: none !important;
        box-shadow: none !important;
    }

    /* --- PANEL KANAN (FORM) --- */
    .fi-simple-main-ctn {
        padding-inline: 1.5rem;
    }

    .fi-simple-main {
        background: #ffffff !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 20px !important;
        box-shadow: 0 20px 45px -20px rgba(15, 23, 42, 0.12) !important;
        max-width: 27rem !important;
        padding: 2.5rem 2.25rem !important;
    }

    .dark .fi-simple-main {
        background: #111827 !important;
        border-color: #1f2937 !important;
        box-shadow: 0 20px 45px -20px rgba(0, 0, 0, 0.55) !important;
    }

    .fi-simple-header {
        margin-bottom: 1.75rem !important;
    }

    .fi-simple-header-heading {
        font-size: 1.65rem !important;
        font-weight: 800 !important;
        letter-spacing: -0.025em !important;
        text-align: left !important;
        color: #0f172a !important;
    }

    .dark .fi-simple-header-heading {
        color: #f8fafc !important;
    }

    .fi-simple-header-subheading {
        text-align: left !important;
        font-size: 0.9rem !important;
        line-height: 1.5 !important;
        color: #64748b !important;
        margin-top: 0.35rem !important;
    }

    /* Input Fields */
    .fi-simple-main .fi-fo-field-wrp {
        margin-bottom: 1.25rem;
    }

    .fi-simple-main .fi-fo-field-label-content {
        font-size: 0.825rem !important;
        font-weight: 600 !important;
        color: #334155 !important;
    }

    .dark .fi-simple-main .fi-fo-field-label-content {
        color: #cbd5e1 !important;
    }

    .fi-simple-main .fi-input-wrp {
        border-radius: 12px !important;
        background-color: #f8fafc !important;
        border: 1.5px solid #e2e8f0 !important;
        box-shadow: none !important;
        transition: all 0.2s ease !important;
    }

    .dark .fi-simple-main .fi-input-wrp {
        background-color: #0f172a !important;
        border-color: #1e293b !important;
    }

    .fi-simple-main .fi-input-wrp:focus-within {
        background-color: #ffffff !important;
        border-color: #1e40af !important;
        box-shadow: 0 0 0 4px rgba(30, 64, 175, 0.12) !important;
    }

    .dark .fi-simple-main .fi-input-wrp:focus-within {
        background-color: #090d16 !important;
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.18) !important;
    }

    .fi-simple-main .fi-input {
        padding-block: 0.65rem !important;
        font-size: 0.95rem !important;
    }

    /* Lupa Kata Sandi */
    .ilsogno-forgot-wrap {
        display: flex;
        justify-content: flex-end;
        margin-top: 0.35rem;
    }

    .ilsogno-forgot {
        font-size: 0.8rem;
        color: #1e40af;
        text-decoration: none;
        font-weight: 600;
        transition: color 0.15s ease;
    }

    .ilsogno-forgot:hover {
        color: #1d4ed8;
        text-decoration: underline;
    }

    .dark .ilsogno-forgot {
        color: #60a5fa;
    }

    /* Tombol Submit */
    .fi-simple-main .fi-btn {
        width: 100% !important;
        border-radius: 12px !important;
        font-weight: 600 !important;
        font-size: 0.95rem !important;
        background: linear-gradient(135deg, #1e3a8a 0%, #0f172a 100%) !important;
        color: #ffffff !important;
        padding-block: 0.8rem !important;
        margin-top: 0.5rem !important;
        border: 1px solid rgba(255, 255, 255, 0.1) !important;
        box-shadow: 0 10px 20px -8px rgba(30, 58, 138, 0.55) !important;
        transition: all 0.2s ease !important;
    }

    .fi-simple-main .fi-btn:hover {
        transform: translateY(-1px);
        background: linear-gradient(135deg, #1d4ed8 0%, #1e293b 100%) !important;
        box-shadow: 0 14px 24px -8px rgba(30, 64, 175, 0.65) !important;
    }

    .fi-simple-main .fi-btn:active {
        transform: translateY(0);
    }

    /* Checkbox Remember Me */
    .fi-simple-main .fi-checkbox-input:checked {
        background-color: #1e40af !important;
        border-color: #1e40af !important;
    }
</style>

<aside class="ilsogno-side" aria-hidden="true">
    <div class="ilsogno-content">
        <h1>{$brand}</h1>
        <p class="ilsogno-tagline">{$tagline}</p>
        {$media}
    </div>
</aside>
HTML;
    }
}