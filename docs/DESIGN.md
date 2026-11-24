---
name: GP Collective Admin Portal
description: Modern Campus Commerce design system for Caraga State University store operations
colors:
  forest-green: "#09271D"
  primary-emerald: "#176B45"
  dark-green: "#0B3D2E"
  page-bg: "#F6F8F5"
  card-bg: "#FFFFFF"
  sage: "#E7F0E9"
  primary-text: "#17231D"
  secondary-text: "#64736A"
  border: "#DFE7E0"
  gold-accent: "#D9A52E"
  success: "#176B45"
  warning: "#B45309"
  danger: "#B91C1C"
  info: "#0D5C75"
typography:
  fontFamily: "Plus Jakarta Sans, Inter, -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif"
  fontMono: "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace"
rounded:
  sm: "4px"
  md: "8px"
  lg: "12px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "32px"
---

# Design System: Modern Campus Commerce

## Overview
The **Modern Campus Commerce** design system provides a high-contrast, restrained, and trustworthy administrative command center for the GP Collective platform at Caraga State University. Built on vanilla CSS with offline-capable assets, it prioritizes task efficiency, scanability, and authentic collegiate identity across CSU Main and Cabadbaran campuses.

## Colors
- **Forest Green (`#09271D`):** Deep brand anchor for sidebar background, high-contrast badges, and primary structure.
- **Dark Green (`#0B3D2E`):** Supporting dark tone for sidebar active states, subtle borders, and header gradients.
- **Primary Emerald (`#176B45`):** Interactive primary color for active links, buttons, and confirmed states.
- **Gold Accent (`#D9A52E`):** University athletic accent for quick actions, highlights, and primary CTA accents.
- **Page Background (`#F6F8F5`):** Cool, glare-free neutral background for extended administrative shifts.
- **Card Background (`#FFFFFF`):** High-clarity white surface for tables, cards, and data metrics.
- **Sage (`#E7F0E9`):** Soft campus green tint for table hover states, badge backgrounds, and secondary badges.
- **Primary Text (`#17231D`):** Deep charcoal-green text providing ≥14:1 contrast on white surfaces.
- **Secondary Text (`#64736A`):** Readable slate-green secondary text for captions, labels, and timestamps (≥4.7:1 contrast).
- **Border (`#DFE7E0`):** Crisp, single-declaration borders separating card headers, rows, and form fields.

### Semantic Colors
- **Success / Completed:** `#176B45` (Background: `#E7F0E9`, Border: `#A3D9BD`)
- **Warning / Pending:** `#B45309` (Background: `#FEF3C7`, Border: `#FCD34D`)
- **Danger / Low Stock / Cancelled:** `#B91C1C` (Background: `#FEE2E2`, Border: `#FCA5A5`)
- **Info / Processing / Cabadbaran:** `#0D5C75` (Background: `#E0F2FE`, Border: `#7DD3FC`)

## Typography
- **Primary Body & Interface:** `Plus Jakarta Sans`, `Inter`, with `-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif` fallbacks.
- **Numeric & Financial Data:** `font-variant-numeric: tabular-nums` strictly applied across order numbers, currency, inventory counts, and percentages to maintain vertical scan rhythm.
- **Scale:**
  - H1 / Page Title: `1.25rem` (700 weight, -0.02em tracking)
  - Card Title: `1.05rem` (700 weight, -0.01em tracking)
  - Section Labels / Table Headers: `0.72rem` (700 weight, +0.05em tracking uppercase)
  - Body / Tables: `0.88rem` (400–600 weight, 1.5 line height)
  - Metric Values: `1.85rem` (800 weight, tabular-nums)

## Layout
- **Fixed Sidebar + Fluid Main:** 260px fixed sidebar with sticky 64px topbar.
- **Responsive Fluid Grid:** 4-column KPI cards on desktop (≥1024px), 2-column on tablet (768px–1023px), 1-column on mobile.
- **Overview Work Area:** Asymmetric 2-column layout (Main tables `1fr`, Side widgets `380px`), stacking cleanly below 1200px.

## Elevation & Depth
- Single-declaration elevation: clean `1px solid var(--color-border)` border.
- Refined micro-shadows: `box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04)` for light cards.
- Restrained hover states: subtle `translateY(-1px)` without artificial heavy glows.

## Shapes
- Cards & Metric Containers: `12px` border radius (`--radius-lg`).
- Buttons & Input Fields: `8px` border radius (`--radius-md`).
- Badges & Pills: `9999px` full radius (`--radius-full`).
- Badges use standardized padding: `4px 10px` with 1px border.

## Components
- **Welcome Banner:** Sophisticated forest gradient (`#09271D` to `#0B3D2E`) with gold CTA and crisp outline buttons.
- **Stat Cards:** Clean white containers with dedicated semantic icon tiles and tabular figure metrics.
- **Data Tables:** Generous vertical padding, fixed nowrap order IDs, distinct primary 1-click status advance buttons, and subtle hover tint.
- **Campus Distribution:** Harmonized progress tracks (Main: Emerald `#176B45`, Cabadbaran: Slate/Gold `#0D5C75` / `#D9A52E`) with percentage badges.
- **Order Status Pipeline:** Unified cards styled with subtle border `#DFE7E0`, hover transitions, and semantic text indicators.

## Do's and Don'ts
- **DO** use `font-variant-numeric: tabular-nums` for all numbers, prices, and stock counts.
- **DO** preserve all existing routes, database queries, CSRF validations, and actions.
- **DON'T** use multi-line hyphenated order numbers; keep them `white-space: nowrap`.
- **DON'T** use random saturated neon colors or generic blue templates.
- **DON'T** add intrusive third-party CDN scripts or fonts that would break offline XAMPP functionality.
