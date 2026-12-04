<?php

namespace App\Http\Requests;

use App\Models\Country;
use App\Models\LandingPage;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Landing page form. Same protections as the booking form (strict patterns, no HTML, encrypted time trap);
 * optional fields are accepted only when the page shows them.
 */
class LandingLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private ?LandingPage $landingPage = null;

    /** The page the form belongs to: published, or a draft for staff testing it in preview. */
    public function page(): LandingPage
    {
        if ($this->landingPage === null) {
            $query = LandingPage::query()->where('locale', app()->getLocale())->where('slug', (string) $this->route('slug'));
            if (! $this->user()?->can('marketing.landing')) {
                $query->published();
            }
            $this->landingPage = $query->firstOrFail();
        }

        return $this->landingPage;
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($v) => is_string($v) ? trim(preg_replace('/\s+/u', ' ', $v)) : $v;
        $this->merge([
            'name' => $trim($this->input('name')),
            'phone' => $trim($this->input('phone')),
            'email' => is_string($this->input('email')) ? (mb_strtolower(trim($this->input('email'))) ?: null) : null,
            'company' => $trim($this->input('company')) ?: null,
            'message' => is_string($this->input('message')) ? (trim($this->input('message')) ?: null) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $noHtml = function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && ($value !== strip_tags($value) || preg_match('/[<>]/', $value))) {
                $fail('no_html');
            }
        };
        $fields = $this->page()->fields();
        $required = $this->page()->requiredFields();
        $field = fn (string $name, array $rules) => in_array($name, $fields, true)
            ? [in_array($name, $required, true) ? 'required' : 'nullable', ...$rules]
            : ['prohibited'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:120', $noHtml, 'not_regex:/https?:|www\./i'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9\s\-()]{6,20}$/'],
            'email' => $field('email', ['string', 'max:190', 'email:rfc,strict']),
            'company' => $field('company', ['string', 'max:160', $noHtml]),
            'country' => $field('country', ['string', Rule::in([...Country::query()->pluck('code')->all(), 'xx'])]),
            'message' => $field('message', ['string', 'max:2000', $noHtml, function (string $a, mixed $v, Closure $fail) {
                if (is_string($v) && preg_match_all('/https?:\/\//i', $v) > 2) {
                    $fail('too_many_links');
                }
            }]),
            'consent' => ['accepted'],
            'form_token' => ['required', 'string', function (string $a, mixed $v, Closure $fail) {
                try {
                    $issued = (int) decrypt($v);
                } catch (DecryptException) {
                    $fail('expired');

                    return;
                }
                $elapsed = time() - $issued;
                if ($elapsed < config('consultation.min_fill_seconds') || $elapsed > 3 * 3600) {
                    $fail('expired');
                }
            }],
        ];
    }

    /** @return array<string, mixed> data stored on the lead */
    public function lead(): array
    {
        return $this->safe()->only(['name', 'phone', 'email', 'company', 'country', 'message']);
    }
}
