<?php

namespace App\Controllers;

/**
 * PaymentController — compatibility facade for the payments domain.
 *
 * The payment domain is intentionally split by ledger:
 * FeeController (fee invoices + payments), SchoolPaymentController
 * (non-fee money) and TeacherPaymentController (staff payroll).
 * This class maps the generic "PaymentController" name onto the
 * primary controller, FeeController.
 */
class PaymentController extends FeeController
{
}
