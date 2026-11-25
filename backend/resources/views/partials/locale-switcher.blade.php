{{-- Language switcher (Arabic / English). POST /locale stores the choice in the omr_locale cookie. --}}
@php($currentLocale = app()->getLocale())
<form method="POST" action="{{ route('locale.update') }}" class="locale-switch" role="group" aria-label="{{ __('Language') }}">
    @csrf
    <button type="submit" name="locale" value="ar" lang="ar" dir="rtl" @class(['locale-switch-btn', 'is-active' => $currentLocale === 'ar']) @if($currentLocale === 'ar') aria-current="true" @endif>العربية</button>
    <button type="submit" name="locale" value="en" lang="en" dir="ltr" @class(['locale-switch-btn', 'is-active' => $currentLocale === 'en']) @if($currentLocale === 'en') aria-current="true" @endif>English</button>
</form>
