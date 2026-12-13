<?php

namespace App\Support;

/** English + Khmer labels used in exported Excel / PDF reports. */
final class ReportLabels
{
    private const LABELS = [
        'daily_title' => ['Daily Product Report', 'របាយការណ៍ផលិតផលប្រចាំថ្ងៃ'],
        'monthly_title' => ['Monthly Product Report', 'របាយការណ៍ផលិតផលប្រចាំខែ'],
        'range_title' => ['Product Report', 'របាយការណ៍ផលិតផល'],
        'period' => ['Period', 'រយៈពេល'],
        'branch_scope' => ['Branch', 'សាខា'],
        'all_branches' => ['All branches', 'គ្រប់សាខា'],
        'generated' => ['Generated', 'បង្កើតនៅ'],
        'summary' => ['Summary', 'សង្ខេប'],
        'status_title' => ['Branch report status', 'ស្ថានភាពរបាយការណ៍តាមសាខា'],
        'detail_title' => ['Details by branch, brand and product', 'ព័ត៌មានលម្អិតតាមសាខា ម៉ាក និងផលិតផល'],
        'no' => ['No.', 'ល.រ'],
        'branch' => ['Branch', 'សាខា'],
        'brand' => ['Brand', 'ម៉ាក'],
        'product' => ['Product', 'ផលិតផល'],
        'code' => ['Code', 'កូដ'],
        'unit' => ['Unit', 'ឯកតា'],
        'purchased' => ['Purchased', 'ទិញ'],
        'free_from_purchase' => ['Free w/ purchase', 'ថែមពីការទិញ'],
        'free_external' => ['External free', 'ឥតគិតថ្លៃខាងក្រៅ'],
        'total_free' => ['Total free', 'ឥតគិតថ្លៃសរុប'],
        'total' => ['Total', 'សរុប'],
        'grand_total' => ['Grand total', 'សរុបរួម'],
        'status' => ['Status', 'ស្ថានភាព'],
        'approved' => ['Approved', 'បានអនុម័ត'],
        'pending' => ['Pending', 'កំពុងរង់ចាំ'],
        'rejected' => ['Rejected', 'បានបដិសេធ'],
        'draft' => ['Draft', 'ព្រាង'],
        'pending_qty' => ['Pending qty (not official)', 'បរិមាណរង់ចាំ (មិនផ្លូវការ)'],
        'reported_days' => ['Reported days', 'ថ្ងៃបានរាយការណ៍'],
        'missing_days' => ['Missing days', 'ថ្ងៃខ្វះរបាយការណ៍'],
        'missing_branches' => ['Branches without a report', 'សាខាដែលមិនទាន់រាយការណ៍'],
        'no_data' => ['No approved data for this period', 'គ្មានទិន្នន័យបានអនុម័តសម្រាប់រយៈពេលនេះ'],
        'note' => ['Official quantities include approved reports only.', 'បរិមាណផ្លូវការរាប់តែរបាយការណ៍ដែលបានអនុម័តប៉ុណ្ណោះ។'],
        'page' => ['Page', 'ទំព័រ'],
        'status_APPROVED' => ['Approved', 'បានអនុម័ត'],
        'status_PARTIAL' => ['Partial', 'មួយផ្នែក'],
        'status_PENDING' => ['Pending', 'កំពុងរង់ចាំ'],
        'status_REJECTED' => ['Rejected', 'បានបដិសេធ'],
        'status_MISSING' => ['Missing', 'ខ្វះរបាយការណ៍'],
    ];

    public static function en(string $key): string
    {
        return self::LABELS[$key][0] ?? $key;
    }

    public static function km(string $key): string
    {
        return self::LABELS[$key][1] ?? '';
    }

    /** "English / ខ្មែរ" on one line, for spreadsheet cells. */
    public static function both(string $key, string $separator = ' / '): string
    {
        return self::en($key).$separator.self::km($key);
    }

    public static function titleKey(string $type): string
    {
        return match ($type) {
            'DAILY' => 'daily_title',
            'MONTHLY' => 'monthly_title',
            default => 'range_title',
        };
    }
}
