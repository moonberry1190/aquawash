"""One-off generator: AquaWash admin, customer app, APIs, Stripe structure -> Word."""
from pathlib import Path

from docx import Document
from docx.oxml.ns import qn
from docx.shared import Pt
from docx.enum.text import WD_LINE_SPACING

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "AquaWash_Admin_Customer_API_Stripe_Structure.docx"


def add_mono_block(doc: Document, text: str) -> None:
    for line in text.strip().splitlines():
        p = doc.add_paragraph()
        p.paragraph_format.line_spacing_rule = WD_LINE_SPACING.SINGLE
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        run = p.add_run(line)
        run.font.name = "Consolas"
        r = run._element.rPr.rFonts
        if r is not None:
            r.set(qn("w:ascii"), "Consolas")
            r.set(qn("w:hAnsi"), "Consolas")
        run.font.size = Pt(9)


def main() -> None:
    doc = Document()
    doc.core_properties.title = "AquaWash — Directory structure"
    doc.core_properties.subject = "Admin, customer app, APIs, Stripe"

    doc.add_heading("AquaWash — File and directory structure", level=0)
    doc.add_paragraph(
        "Workspace root: " + str(ROOT)
    )
    doc.add_paragraph(
        "This document summarizes where the staff admin UI, Flutter customer app, "
        "customer-facing REST APIs, and Stripe-related code live in the repository."
    )

    # --- Admin ---
    doc.add_heading("1. Admin (staff browser UI — PHP)", level=1)
    doc.add_paragraph(
        "Primary path: admin-web/php/ — session-based admin dashboard, bookings, "
        "slots, packages, reports, refunds, invoices, settings, loyalty ML UI, and admin AI chat."
    )
    doc.add_paragraph("admin-web/php/ tree:")
    add_mono_block(
        doc,
        r"""
admin-web/php/
|-- admin_ai/
|   |-- chat.php
|   `-- index.php
|-- assets/
|   |-- admin_ai.css, admin_ai.js, bookings.js, bookings_module.css
|   |-- dashboard_charts.js, dashboard_page.css, login.css, login_logo.png
|   |-- packages.js, packages_module.css, reports.css, slots.js, slots_module.css
|   `-- users_module.css
|-- bookings/index.php
|-- includes/
|   |-- admin_ai_client.php, admin_flash.php, admin_layout.php, admin_layout_end.php
|   |-- admin_paths.php, app_timezone.php, auth.php, config.php
|   |-- config.local.php, config.local.php.example, database.php
|   |-- bookings_repo.php, dashboard_repo.php, invoices_repo.php
|   |-- loyalty_ml_repo.php, loyalty_ml_runner.php, loyalty_repo.php
|   |-- packages_repo.php, refunds_repo.php, reports_fragment.php, reports_render.php
|   |-- reports_repo.php, settings_repo.php, slots_repo.php, transactions_repo.php
|   `-- users_repo.php
|-- invoices/download.php, index.php
|-- loyalty_ml/index.php
|-- packages/index.php
|-- refunds/index.php
|-- reports/
|   |-- cancelled_slots.php, daily_booking_slots.php, export.php, index.php
|   |-- package_wise_bookings.php, report_view.php, sales_daily_monthly.php
|   `-- weekly_monthly_summary.php
|-- settings/index.php
|-- slots/index.php
|-- tools/check_admin_login.php, set_local_admin_password.php
|-- transactions/index.php
|-- users/edit.php, index.php
|-- views/dashboard_content.php, dashboard_grid.php
|-- .gitignore, .htaccess
|-- dashboard.php, index.php, login_page.php
`-- logout.php
""",
    )
    doc.add_paragraph(
        "Other admin-web folders (supporting, not full trees): "
        "admin-web/ai/ (FastAPI admin AI proxy), "
        "admin-web/aqua_admin_* (static HTML/CSS reference UIs), "
        "admin-web/Extra docs/, admin-web/storage/, admin-web/reset_password.php."
    )

    # --- Customer app ---
    doc.add_heading("2. Customer app (Flutter)", level=1)
    doc.add_paragraph(
        "Primary path: customer-app/lib/ — routes, features, and API client. "
        "Project metadata: customer-app/pubspec.yaml, platforms under android/, ios/, etc."
    )
    doc.add_paragraph("customer-app/lib/ tree (platform folders android/ios/… omitted):")
    add_mono_block(
        doc,
        r"""
customer-app/lib/
|-- core/
|   |-- api/account_block_notice.dart, api_client.dart, api_exception.dart
|   |-- branding/brand_assets.dart
|   |-- config/stripe_config.dart
|   |-- router/app_router.dart
|   |-- storage/auth_storage.dart, onboarding_storage.dart
|   |-- theme/app_colors.dart, app_theme.dart
|   `-- widgets/brand_logo.dart
|-- features/
|   |-- auth/ (data, models, providers, screens, widgets)
|   |-- booking/
|   |-- bookings/
|   |-- home/
|   |-- invoices/data/
|   |-- onboarding/
|   |-- packages/
|   |-- payment/  (checkout, payment intent models, repository)
|   |-- profile/screens/
|   |-- refunds/
|   |-- splash/
|   `-- vehicles/
|-- app.dart
`-- main.dart
""",
    )
    doc.add_paragraph(
        "Also at customer-app/: assets/, test/, tools/, analysis_options.yaml, README.md."
    )

    # --- APIs ---
    doc.add_heading("3. APIs (REST — PHP under admin-web/api/)", level=1)
    doc.add_paragraph(
        "Bootstrap: admin-web/api/_bootstrap.php, admin-web/api/index.php. "
        "Customer JWT/Bearer flows under admin-web/api/customer/; auth under admin-web/api/auth/."
    )
    doc.add_paragraph("admin-web/api/ tree:")
    add_mono_block(
        doc,
        r"""
admin-web/api/
|-- auth/
|   |-- forgot_password.php, login.php, logout.php, me.php, register.php
|-- config/
|   |-- .gitignore, company.php, stripe.php
|-- customer/
|   |-- home.php
|   |-- bookings/cancel.php, create.php, list.php
|   |-- invoices/download.php, download_url.php
|   |-- packages/list.php
|   |-- payments/confirm.php, create_intent.php
|   |-- refunds/create.php, list.php
|   |-- slots/list.php
|   `-- vehicles/create.php, delete.php, list.php, update.php, _form.php
|-- _lib/
|   |-- invoice_pdf.php, invoice_template.php, refunds.php
|   |-- stripe_client.php, wash_progress.php
|-- .htaccess, index.php
`-- _bootstrap.php
""",
    )

    # --- Stripe ---
    doc.add_heading("4. Stripe (configuration and payment flow)", level=1)
    doc.add_paragraph(
        "Server keys and currency: admin-web/api/config/stripe.php (not committed secrets pattern; "
        "see .gitignore in config/). Stripe SDK bootstrap: admin-web/api/_lib/stripe_client.php."
    )
    doc.add_paragraph(
        "Payment intents and confirmation for the app: "
        "admin-web/api/customer/payments/create_intent.php, confirm.php."
    )
    doc.add_paragraph(
        "PHP dependency (Composer): admin-web/composer.json requires stripe/stripe-php; "
        "installed copy under admin-web/vendor/stripe/stripe-php/ (generated — do not edit by hand)."
    )
    doc.add_paragraph(
        "Flutter publishable key / PaymentSheet: customer-app/lib/core/config/stripe_config.dart; "
        "UI and repository: customer-app/lib/features/payment/."
    )
    doc.add_paragraph("Optional local notes at repo root: stripe settings.txt")

    doc.add_heading("Stripe-related paths (quick list)", level=2)
    add_mono_block(
        doc,
        r"""
admin-web/composer.json                          (stripe/stripe-php requirement)
admin-web/api/config/stripe.php
admin-web/api/_lib/stripe_client.php
admin-web/api/customer/payments/create_intent.php
admin-web/api/customer/payments/confirm.php
admin-web/vendor/stripe/stripe-php/              (Composer install)
customer-app/lib/core/config/stripe_config.dart
customer-app/lib/features/payment/
stripe settings.txt                              (project root)
""",
    )

    doc.save(OUT)
    print("Wrote:", OUT)


if __name__ == "__main__":
    main()
