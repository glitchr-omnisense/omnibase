<?php

namespace Base\Service;

use Base\Database\Nullable;
use Base\Repository\Analytics\PageViews;
use Base\Repository\Analytics\Visits;
use Base\Repository\Analytics\PageVisits;
use Omnibridge\Persistence\UnitOfWork;
use Base\Entity\Analytics\PageView;
use Base\Entity\Analytics\Visit;
use Base\Service\Analytics\UserAgentClassifier;

/**
 * Single entry point for this app's traffic counters: page views (a raw
 * hit count per path) plus two independent unique-subject counters -
 * anonymous "visitors" (cookie-identified, see the consent note on
 * trackVisitor()) and authenticated "users" (Base\Entity\User ids) - both
 * sliceable by the same time windows (today/24h, 7 days, 30 days, all
 * time) because they're built on the exact same underlying mechanism
 * (Base\Entity\Analytics\Visit's daily presence rows), just keyed
 * differently. Storage/aggregation strategy lives in the two repositories;
 * this class is the only thing application code (a request subscriber, an
 * admin sidebar widget, ...) needs to know about.
 */
class Analytics
{
    public function __construct(
        private readonly PageViews $pageViews,
        private readonly Visits $visits,
        private readonly UserAgentClassifier $userAgentClassifier,
        // Nullable so a caller wiring the first three by hand keeps working;
        // without it unique views are simply not recorded.
        private readonly ?PageVisits $pageVisits = null,
        // The repositories' unit of work: with no persistence installed (Base\Database\Nullable\UnitOfWork) nothing is recorded.
        private readonly ?UnitOfWork $unitOfWork = null,
    ) {
    }

    /**
     * Call once per trackable request. $visitorId is the ANALYTICS/
     * VISITOR_ID cookie value if present - deliberately never generated or
     * set here: that cookie is written client-side via Cookie.set("ANALYTICS",
     * "VISITOR_ID", ...) (see @glitchr/flowjs/cookie), which silently no-ops
     * without consent. A visit with no visitor cookie still counts toward
     * pageViews() (an anonymous hit, no identity involved) but never
     * toward uniqueVisitors() - consent is what turns a hit into a
     * de-duplicated visitor, not the other way around. $userId has no such
     * gating: it's the already-authenticated session's own account.
     *
     * $userAgent decides which PageView::SOURCE_* bucket the hit lands in
     * (via UserAgentClassifier) - null (the default, used by callers that
     * never had an HTTP request to read a header from, e.g. this class's
     * own test suite) is treated as SOURCE_HUMAN rather than run through
     * the classifier, which would otherwise classify a truly empty/missing
     * User-Agent as SOURCE_BOT. A hit classified as anything other than
     * SOURCE_HUMAN never reaches the visitor/user presence tables below -
     * a crawler's stray cookie or session should never count as a real
     * unique visitor.
     */
    public function track(string $path, ?string $visitorId = null, ?string $userId = null, ?string $userAgent = null): void
    {
        // No persistence installed: no table to count in, the page is served all the same.
        if ($this->unitOfWork instanceof Nullable\UnitOfWork) {
            return;
        }

        // Raw "now", not "today" - both repositories bucket this down to
        // the top of its own hour before writing (see PageViewRepository::
        // incrementView()/VisitRepository::recordPresence()), which is
        // what lets dailyBreakdown()'s "today" row now come from up to 24
        // real hourly rows instead of being the storage grain itself.
        $now = new \DateTimeImmutable("now", self::utc());
        $source = $userAgent !== null ? $this->userAgentClassifier->classify($userAgent) : PageView::SOURCE_HUMAN;

        $this->pageViews->incrementView($path, $now, $source);

        if ($source !== PageView::SOURCE_HUMAN) {
            return;
        }

        // Presence per page too: that pair (subject, page) is what a unique
        // view is. Same subjects, same gating - a consented visitor cookie or
        // an authenticated account - so unique views never count anybody
        // uniqueVisitors()/uniqueUsers() would not.
        if ($visitorId !== null && $visitorId !== "") {
            $this->visits->recordPresence(Visit::TYPE_VISITOR, $visitorId, $now);
            $this->pageVisits?->recordPresence($path, Visit::TYPE_VISITOR, $visitorId, $now);
        }
        if ($userId !== null && $userId !== "") {
            $this->visits->recordPresence(Visit::TYPE_USER, $userId, $now);
            $this->pageVisits?->recordPresence($path, Visit::TYPE_USER, $userId, $now);
        }
    }

    /**
     * Total hits. $path null = every page (site-wide). $source null = every
     * source combined (human + bot + ai); pass a PageView::SOURCE_*
     * constant to see just that bucket's hits.
     */
    public function pageViews(?string $path = null, ?string $window = null, ?string $source = null): int
    {
        return $this->pageViews->countViews($path, self::resolveWindow($window), $source);
    }

    /**
     * Distinct anonymous (cookie-consented) visitors.
     */
    public function uniqueVisitors(?string $window = null): int
    {
        return $this->visits->countUnique(Visit::TYPE_VISITOR, self::resolveWindow($window));
    }

    /**
     * Unique views: distinct (page, identified subject) pairs in the window.
     *
     * pageViews() counts hits - a reload is a view. This counts a person on a
     * page once. Only identified subjects can be told apart, so the two are
     * not comparable as "x% of views were unique": an anonymous visitor who
     * declined the cookie produces views and no unique view at all.
     */
    public function uniqueViews(?string $window = null, ?string $path = null): int
    {
        return $this->pageVisits?->countUnique(self::resolveWindow($window), $path) ?? 0;
    }

    /**
     * Retention over two back-to-back windows of $days days, the second
     * ending today: the share of subjects active in the earlier window who
     * came back in the later one, per subject type, as a percentage.
     *
     * Same day boundaries as dailyBreakdown(), so "7" means the same seven
     * days the chart shows. Null when nobody was active in the earlier
     * window (no base to be a share of), or when $days is null - "all time"
     * has no earlier window.
     *
     * @return array{visitors: ?float, users: ?float}
     */
    public function retention(?int $days = 7): array
    {
        $retention = ["visitors" => null, "users" => null];
        if (null === $days || $days < 1) {
            return $retention;
        }

        $currentSince = new \DateTimeImmutable(($days - 1) . " days ago midnight", self::utc());
        $previousSince = $currentSince->modify("-{$days} days");

        foreach (["visitors" => Visit::TYPE_VISITOR, "users" => Visit::TYPE_USER] as $key => $type) {
            $counts = $this->visits->returning($type, $previousSince, $currentSince);
            $retention[$key] = $counts["previous"] > 0
                ? round(($counts["returning"] / $counts["previous"]) * 100, 1)
                : null;
        }

        return $retention;
    }

    /**
     * Distinct authenticated user accounts active in the window.
     */
    public function uniqueUsers(?string $window = null): int
    {
        return $this->visits->countUnique(Visit::TYPE_USER, self::resolveWindow($window));
    }

    /**
     * The set of numbers an admin sidebar widget wants at a glance -
     * every counter across every standard window in one round trip's
     * worth of queries (9 small aggregate queries, all against the tiny
     * daily-rollup tables - cheap regardless of how much traffic has
     * accumulated behind them).
     */
    public function summary(): array
    {
        $windows = ["today", "7d", "30d", "all"];

        $summary = [];
        foreach ($windows as $window) {
            $summary[$window] = [
                "pageViews" => $this->pageViews(null, $window),
                "pageViewsHuman" => $this->pageViews(null, $window, PageView::SOURCE_HUMAN),
                "pageViewsBot" => $this->pageViews(null, $window, PageView::SOURCE_BOT),
                "pageViewsAi" => $this->pageViews(null, $window, PageView::SOURCE_AI),
                "uniqueVisitors" => $this->uniqueVisitors($window),
                "uniqueUsers" => $this->uniqueUsers($window),
                "uniqueViews" => $this->uniqueViews($window),
            ];
        }

        return $summary;
    }

    /**
     * Day-by-day series for the last $days calendar days (oldest first,
     * today included) - the raw data a dashboard trend chart plots
     * directly. Unlike summary()'s window totals, a day with genuinely
     * zero activity is filled in as 0 rather than omitted, so a chart
     * never has to guess at a gap in the x-axis.
     *
     * $days = null means "all time": since the earliest day anything was
     * ever tracked (today, if nothing ever was - a 1-day series rather
     * than an empty one, so callers never have to special-case "no data
     * yet" separately from "no data in this window").
     *
     * $path null means every page summed together (the original, site-
     * wide semantics); pass an exact path to scope the PAGE-VIEW columns
     * to one page instead (e.g. a single Article's own traffic trend), or
     * a list of paths to scope to any of them (e.g. every Article's own
     * __toLink(), for a whole-class rollup - there's no single stable
     * path PREFIX shared by every instance of a class in this app's
     * routing, so "all articles" means the exact set of their own
     * generated links, not a LIKE pattern).
     * uniqueVisitors/uniqueUsers stay SITE-WIDE regardless of $path - the
     * underlying presence records (Visit) have no path of their own at
     * all (see Visit's own docblock), so "unique visitors to this one
     * page" isn't a question this data model can answer yet. A $path-
     * scoped caller should simply not read those two columns rather than
     * this method fabricating a page-specific number it can't back up.
     *
     * @param string|string[]|null $path
     *
     * @return array<int, array{date: string, pageViews: int, pageViewsHuman: int, pageViewsBot: int, pageViewsAi: int, uniqueVisitors: int, uniqueUsers: int}>
     */
    public function dailyBreakdown(?int $days = 14, string|array|null $path = null): array
    {
        if (null === $days) {
            $since = $this->pageViews->earliestDate() ?? new \DateTimeImmutable("today", self::utc());
            $days = (int) $since->diff(new \DateTimeImmutable("today", self::utc()))->format("%a") + 1;
        } else {
            $since = new \DateTimeImmutable(($days - 1) . " days ago midnight", self::utc());
        }

        $pageViews = $this->pageViews->dailyBreakdown($since, $path);
        $pageViewsBySource = $this->pageViews->dailyBreakdownBySource($since, $path);
        $visitors = $this->visits->dailyBreakdown(Visit::TYPE_VISITOR, $since);
        $users = $this->visits->dailyBreakdown(Visit::TYPE_USER, $since);
        // Scoped to $path like the page-view columns: unlike visitors and
        // users, a unique view belongs to a page.
        $views = $this->pageVisits?->dailyBreakdown($since, $path) ?? [];

        $emptySource = [PageView::SOURCE_HUMAN => 0, PageView::SOURCE_BOT => 0, PageView::SOURCE_AI => 0];

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $since->modify("+{$i} days")->format("Y-m-d");
            $bySource = $pageViewsBySource[$date] ?? $emptySource;
            $series[] = [
                "date" => $date,
                "pageViews" => $pageViews[$date] ?? 0,
                "pageViewsHuman" => $bySource[PageView::SOURCE_HUMAN],
                "pageViewsBot" => $bySource[PageView::SOURCE_BOT],
                "pageViewsAi" => $bySource[PageView::SOURCE_AI],
                "uniqueVisitors" => $visitors[$date] ?? 0,
                "uniqueUsers" => $users[$date] ?? 0,
                "uniqueViews" => $views[$date] ?? 0,
            ];
        }

        return $series;
    }

    /**
     * Hour-by-hour series for TODAY only (hour 0 through the current hour,
     * oldest first) - the one range short enough that a per-hour curve is
     * actually legible, unlike dailyBreakdown()'s calendar-day grain. No
     * hours past "now" are included (an all-zero flat tail for the rest of
     * the day would just read as "no traffic yet", not as "hasn't happened
     * yet" - the two look identical on a chart, so there's no honest way
     * to zero-fill them).
     *
     * Same $path convention as dailyBreakdown().
     *
     * @param string|string[]|null $path
     *
     * @return array<int, array{date: string, pageViews: int, pageViewsHuman: int, pageViewsBot: int, pageViewsAi: int, uniqueVisitors: int, uniqueUsers: int}>
     */
    public function hourlyBreakdown(string|array|null $path = null): array
    {
        $since = new \DateTimeImmutable("today", self::utc());
        $currentHour = (int) (new \DateTimeImmutable("now", self::utc()))->format("H");

        $pageViews = $this->pageViews->hourlyBreakdown($since, $path);
        $pageViewsBySource = $this->pageViews->hourlyBreakdownBySource($since, $path);
        $visitors = $this->visits->hourlyBreakdown(Visit::TYPE_VISITOR, $since);
        $users = $this->visits->hourlyBreakdown(Visit::TYPE_USER, $since);
        $views = $this->pageVisits?->hourlyBreakdown($since, $path) ?? [];

        $emptySource = [PageView::SOURCE_HUMAN => 0, PageView::SOURCE_BOT => 0, PageView::SOURCE_AI => 0];

        $series = [];
        for ($hour = 0; $hour <= $currentHour; $hour++) {
            $date = $since->modify("+{$hour} hours")->format("Y-m-d H:i:s");
            $bySource = $pageViewsBySource[$date] ?? $emptySource;
            $series[] = [
                "date" => $date,
                "pageViews" => $pageViews[$date] ?? 0,
                "pageViewsHuman" => $bySource[PageView::SOURCE_HUMAN],
                "pageViewsBot" => $bySource[PageView::SOURCE_BOT],
                "pageViewsAi" => $bySource[PageView::SOURCE_AI],
                "uniqueVisitors" => $visitors[$date] ?? 0,
                "uniqueUsers" => $users[$date] ?? 0,
                "uniqueViews" => $views[$date] ?? 0,
            ];
        }

        return $series;
    }

    /**
     * This $days-day window vs the $days days before it, as a signed
     * percentage per counter - the "up/down vs the prior period" badge a
     * dashboard trend card needs, generalized from what used to be a
     * hardcoded 7-vs-7 (see weekOverWeekChange(), now just this with
     * $days=7 - kept as its own method since existing callers already
     * expect that exact contract). Reuses dailyBreakdown($days*2) rather
     * than four more window queries: the same rows already answer both
     * halves. $days=null (an "all time" window has no prior period to
     * compare against) short-circuits to every counter null, same shape
     * as the "prior period was zero" case below.
     *
     * @return array{pageViews: ?float, pageViewsHuman: ?float, pageViewsBot: ?float, pageViewsAi: ?float, uniqueVisitors: ?float, uniqueUsers: ?float}
     *         null when the prior period was zero (no meaningful percentage to show) or $days is null
     */
    public function periodOverPeriodChange(?int $days): array
    {
        $keys = ["pageViews", "pageViewsHuman", "pageViewsBot", "pageViewsAi", "uniqueVisitors", "uniqueUsers", "uniqueViews"];

        if (null === $days) {
            return \array_fill_keys($keys, null);
        }

        $series = $this->dailyBreakdown($days * 2);
        $previousPeriod = \array_slice($series, 0, $days);
        $currentPeriod = \array_slice($series, $days, $days);

        $sum = fn(array $days, string $key) => array_sum(array_column($days, $key));

        $result = [];
        foreach ($keys as $key) {
            $previous = $sum($previousPeriod, $key);
            $current = $sum($currentPeriod, $key);
            $result[$key] = $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null;
        }

        return $result;
    }

    /**
     * @return array{pageViews: ?float, pageViewsHuman: ?float, pageViewsBot: ?float, pageViewsAi: ?float, uniqueVisitors: ?float, uniqueUsers: ?float}
     */
    public function weekOverWeekChange(): array
    {
        return $this->periodOverPeriodChange(7);
    }

    /**
     * "today"/"24h" (kept as two spellings of the same thing - this is a
     * calendar-day bucket, not a true rolling 24h window: the daily-rollup
     * storage can't distinguish "3am today" from "11pm today" any finer
     * than that, which is the standard, deliberate trade-off of a daily-
     * aggregate design over a raw event log), "7d", "30d", null/"all".
     */
    /**
     * The one timezone analytics are written and read in.
     *
     * BaseBundle sets PHP's default timezone from the VISITOR's timezone
     * cookie on every request, so a bare `new \DateTimeImmutable()` here
     * followed whoever was browsing: two hits in the same minute landed in
     * buckets hours apart, and "today" meant a different day to each admin.
     * UTC is what every entity datetime column already stores
     * (DateTimeTypeUTC), and it is the only choice that does not depend on
     * the request.
     */
    private static function utc(): \DateTimeZone
    {
        return new \DateTimeZone("UTC");
    }

    /**
     * A bucket key from dailyBreakdown()/hourlyBreakdown(), as a date to show.
     *
     * Hourly keys ("Y-m-d H:i:s", UTC) are shifted to the viewer's own
     * timezone, so 11:00 UTC reads 13:00 in Paris. Daily keys ("Y-m-d") are
     * UTC calendar days and are shown as they are: shifting their midnight
     * would move the date back a day for anyone west of Greenwich.
     */
    public static function displayBucket(string $bucket): \DateTimeImmutable
    {
        $date = new \DateTimeImmutable($bucket, self::utc());

        return strlen($bucket) > 10
            ? $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            : $date;
    }

    private static function resolveWindow(?string $window): ?\DateTimeImmutable
    {
        return match ($window) {
            null, "all" => null,
            "today", "24h" => new \DateTimeImmutable("today", self::utc()),
            "7d" => new \DateTimeImmutable("-6 days", self::utc()),
            "30d" => new \DateTimeImmutable("-29 days", self::utc()),
            default => throw new \InvalidArgumentException("Unknown analytics window: \"{$window}\" (expected one of: today, 24h, 7d, 30d, all)"),
        };
    }
}
