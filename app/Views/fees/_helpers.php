<?php

function fee_status_badge(array $inv): string
{
    $status = App\Models\FeeInvoice::statusOf($inv);
    $map = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger', 'waived' => 'muted'];
    $badge = '<span class="badge badge-' . ($map[$status] ?? 'muted') . '">' . ucfirst($status) . '</span>';
    if (App\Models\FeeInvoice::isOverdue($inv)) {
        $badge .= ' <span class="badge badge-danger">overdue</span>';
    }
    return $badge;
}
