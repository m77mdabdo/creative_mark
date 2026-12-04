# Media Buyer Dashboard — System design

> لوحة تحكم منفصلة للميديا باير: البيكسلات والتاجز، تتبع مصدر كل عميل، أحداث التحويل، وصفحات هبوط بهوية Creative Mark.
> Status: implemented on branch `feature/media-buyer-dashboard` (see task table at the end).

## 1. الفكرة في سطرين

الميديا باير بيدخل على رابط خاص بيه (`/marketing`) بحساب دوره **Media Buyer**. من هناك بيحط أكواد البيكسلات، يبني صفحات الهبوط، يعمل روابط UTM، ويشوف كل عميل جه منين وأنهي حملة جابته. مش بيشوف ولا يقدر يعدّل أي حاجة في لوحة المحتوى الأساسية (`/admin`)، ولا العكس.

## 2. رسمة السيستم

```mermaid
flowchart LR
    subgraph Ads["منصات الإعلانات"]
        G[Google Ads / GA4 / GTM]
        M[Meta]
        T[TikTok]
        S[Snapchat]
    end

    V((الزائر)) -- "يضغط الإعلان\n?utm_source=…&gclid=…" --> LP

    subgraph Site["الموقع العام (Inertia + React)"]
        LP["صفحة هبوط /{locale}/lp/{slug}\nأو أي صفحة في الموقع"]
        CA["CaptureAttribution middleware\nيحفظ UTM + click ids في كوكي أول طرف 90 يوم"]
        CB["Consent banner\n(Google Consent Mode v2)"]
        TR["tracking.ts\nيحمّل البيكسلات بعد الموافقة\nويبعت PageView / Lead / Contact"]
        F1["فورم صفحة الهبوط"]
        F2["حجز الاستشارة"]
    end

    LP --> CA
    LP --> CB --> TR
    TR -- "Lead + event_id" --> Ads
    F1 -- POST --> L1[(campaign_leads)]
    F2 -- POST --> L2[(consultation_requests)]
    CA -. "الكوكي" .-> F1 & F2
    L1 & L2 --> AT[(lead_attributions\nsource · medium · campaign · gclid · fbclid · ttclid · sccid)]
    L1 -- "Conversions API (server)\nنفس event_id" --> M

    subgraph MP["لوحة الميديا باير /marketing"]
        D1[Dashboard: ليدز حسب المصدر والحملة والصفحة]
        D2[Tracking settings: IDs البيكسلات]
        D3[Landing pages builder]
        D4[Campaign leads + CSV للـ offline conversions]
        D5[UTM link builder]
    end

    D2 -- settings.tracking --> TR
    D3 -- landing_pages --> LP
    AT & L1 --> D1 & D4

    subgraph AP["لوحة الإدارة /admin (فريق المبيعات)"]
        A1[طلبات الاستشارة + مصدرها]
        A2[ليدز الحملات للمتابعة]
    end
    AT --> A1
    L1 --> A2
```

## 3. ازاي بيشتغل (خطوة بخطوة)

1. **الإعلان** بيوجّه الزائر على رابط فيه UTM (بيتعمل من UTM link builder) والمنصة بتضيف `gclid` أو `fbclid` أو `ttclid` أو `ScCid` لوحدها.
2. **CaptureAttribution** (middleware على كل صفحات الموقع العام) بيقرأ القيم دي، ينضّفها (طول أقصى وحروف مسموحة بس)، ويحفظها في كوكي `cm_attr` مشفّر لمدة 90 يوم. آخر زيارة جاية من حملة هي اللي بتتحسب (last non-direct touch)، ومعاها أول صفحة دخلها وموقع الإحالة.
3. **البانر** بيسأل الزائر عن الموافقة. قبل الموافقة Google Consent Mode بيبقى `denied` ومفيش أي بيكسل إعلاني بيتحمّل. بعد الموافقة `tracking.ts` بيحمّل بس البيكسلات اللي ليها ID في الإعدادات.
4. **مع كل تنقل** في الموقع (Inertia SPA) بيتبعت `PageView` لكل المنصات.
5. **لما العميل يبعت الفورم** (صفحة هبوط أو حجز استشارة):
   - السيرفر بيحفظ الليد + صف في `lead_attributions` من الكوكي.
   - صفحة/رسالة الشكر بتبعت حدث `Lead` بـ `event_id` = رقم الطلب (مرة واحدة بس حتى لو عمل refresh، وطلبات السبام مش بتتحسب).
   - لو Meta Conversions API متفعل، السيرفر بيبعت نفس الحدث بنفس `event_id` علشان Meta تشيل التكرار.
6. **ضغطة واتساب / تليفون / إيميل** بتبعت حدث `Contact`.
7. **الميديا باير** بيشوف في الداشبورد: عدد الليدز حسب المصدر والحملة، أداء كل صفحة هبوط (زيارات، ليدز، نسبة التحويل)، ويصدّر CSV فيه `gclid` لرفعه كـ offline conversions.

### خريطة الأحداث

| حدث الموقع | GA4 / GTM (dataLayer) | Meta | TikTok | Snapchat | Google Ads |
|---|---|---|---|---|---|
| فتح صفحة | `page_view` | `PageView` | `page()` | `PAGE_VIEW` | (عن طريق gtag) |
| ليد (فورم/حجز) | `generate_lead` | `Lead` | `SubmitForm` | `SIGN_UP` | `conversion` بالـ label |
| واتساب/تليفون/إيميل | `contact` | `Contact` | `Contact` | — | — |

## 4. الصلاحيات والأمان

| الصلاحية | Super Admin | Media Buyer | ملاحظة |
|---|---|---|---|
| `marketing.access` | ✓ | ✓ | دخول `/marketing` |
| `marketing.tracking` | ✓ | ✓ | تعديل IDs البيكسلات |
| `marketing.landing` | ✓ | ✓ | بناء ونشر صفحات الهبوط |
| `marketing.leads` | ✓ | ✓ | رؤية ليدز الحملات (التليفون والإيميل متخفيين جزئيًا) |
| `marketing.export` | ✓ | ✓ | CSV للـ offline conversions (بدون بيانات شخصية) |

- الميديا باير **مش** معاه `admin.access`، فمش بيدخل `/admin`. وأدوار `/admin` مش بتدخل `/marketing` إلا Super Admin.
- نفس تسجيل الدخول بكود على الإيميل (MFA) اللي في لوحة الإدارة.
- IDs البيكسلات بتتحقق بـ regex صارم قبل الحفظ، وبتتطبع في الصفحة كـ JSON مش كـ HTML، فمفيش XSS.
- توكن Conversions API بيتخزن مشفّر (`encrypted` cast) ومش بيتبعت للمتصفح أبدًا ولا بيظهر بعد الحفظ.
- فورم صفحة الهبوط: honeypot + time trap + rate limit + منع HTML، زي فورم الحجز بالظبط.
- البيكسلات مش بتشتغل في `/admin` ولا `/marketing` ولا في وضع المعاينة.
- كل تعديل في الإعدادات أو صفحات الهبوط بيتسجل في Activity log.
- صفحات الهبوط `noindex` ومش في sitemap (علشان ما تتنافسش مع صفحات الموقع في جوجل).

## 5. قاعدة البيانات (جداول جديدة بس، مفيش تعديل على جداول موجودة)

- `landing_pages`: slug, locale, status, title, meta_description, theme, blocks (JSON), form (JSON), thank_you (JSON), published_at, timestamps.
- `campaign_leads`: reference, landing_page_id, name, phone, email, company, country, message, status, locale, consent_at, ip_hash, user_agent, notes, timestamps.
- `lead_attributions`: morph إلى الليد (`campaign_leads` أو `consultation_requests`) + utm_source/medium/campaign/term/content, gclid, fbclid, ttclid, sccid, landing_path, referrer_host, touched_at.
- `landing_page_stats`: landing_page_id, date, views, leads (لحساب نسبة التحويل).
- الإعدادات في جدول `settings` الموجود (group = `tracking`).

## 6. التاسكات

| ID | Priority | Goal | Status |
|---|---|---|---|
| MB-01 | P0 | لوحة `/marketing` منفصلة + دور Media Buyer + صلاحيات | see README / PR |
| MB-02 | P0 | إعدادات البيكسلات (GTM, GA4, Meta, TikTok, Snap, Google Ads) من اللوحة | see README / PR |
| MB-03 | P0 | التقاط UTM و click ids وحفظ مصدر كل ليد | see README / PR |
| MB-04 | P0 | البانر (Consent Mode v2) + أحداث التحويل | see README / PR |
| MB-05 | P1 | منشئ صفحات الهبوط + فورم الليدز + إشعار الفريق | see README / PR |
| MB-06 | P1 | داشبورد التقارير + UTM builder + CSV export | see README / PR |
| MB-07 | P2 | Meta Conversions API من السيرفر | see README / PR |

كل تاسك فيه: الملفات، معايير القبول، والتستات في `docs/media-buying/TASKS.md`.
