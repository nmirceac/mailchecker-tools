# Domain reports

What a domain shows the world, in one call (token ability `domains:report`, granted to every application):

```php
$report = Mailcheck::domainReport('example.com');                    // waits for it, a few seconds
$report = Mailcheck::domainReport('example.com', webshot: true);     // with a picture of the homepage (up to 30 s more)
$report = Mailcheck::domainReport('example.com', async: true);       // pending at once; the webhook brings it
Mailcheck::getDomainReport($report['id']);
Mailcheck::domainReports(['domain' => 'example.com']);
```

## The answer

* `findings`: what the parts mean, problems first: `[{key, level, message}]` with `level` `problem`, `warning`,
  `info` or `ok` (`mail.spf_missing`, `mail.spf_pass_all`, `mail.spf_lookups`, `mail.dmarc_missing`,
  `mail.dmarc_none`, `web.https_down`, `web.no_redirect`, `web.certificate_expiring`, `safety.listed`,
  `registration.expiring`, …).
* `dns`: `addresses` (`ip`, `version`, `country_code`, `country`, `city`, `isp`, `asn`), `nameservers`, `caa`.
* `mail`: `mx` (`host`, `priority`), `provider` (`key`, `label`: Google Workspace, Microsoft 365, …), `spf`
  (`record`, `all`, `includes`, `lookups` against the limit of 10, `too_many_lookups`, `error`), `dmarc` (`record`,
  `policy`, `subdomain_policy`, `percent`, `reports_to`), `dkim` (`selectors` found among the common ones tried:
  keys can't be listed), `mta_sts`, `tls_rpt`, `catch_all` (what the Mail Checker's own checks found, or null).
* `web`: `http` and `https` (`hops` with each `url`, `status`, `location`; `final_url`, `status`, `error`),
  `redirects_to_https`, `certificate` (`issuer`, `expires_at`, `days_left`, `verified`, `error`).
* `safety`: `listed`, `reason`, `message`, `google_asked` (the blocked sites and Google's Web Risk list).
* `registration`: `registrar`, `created_at`, `expires_at`, `status` from the registry's RDAP; `error` where the
  registry has no RDAP server (.ro and .it among them).
* `webshot`: the homepage's webshot (as `Mailcheck::getWebshot()` gives it) when asked, else null.
* `status`: `completed`, `failed`, or `pending` (async, or the webshot still being taken).

## Waiting and the webhook

A report still pending when the call returns comes later as webhook `domain.reported`, announced with
`MailcheckerTools\Events\DomainReported` (`$event->report`, `completed()`, `findings()`):

```php
Event::listen(DomainReported::class, function (DomainReported $event) {
    foreach ($event->findings() as $finding) { /* … */ }
});
```

`domainReport()` waits 60 seconds by default (`$timeout`), which covers the platform's 30-second wait for a webshot.

## In your tests

`Mailcheck::fake()` answers `domainReport()` with a small report (pending with `async: true`), keeps them for
`getDomainReport()` and `domainReports()`, and `$fake->assertDomainReported('example.com')` checks one was asked for.
