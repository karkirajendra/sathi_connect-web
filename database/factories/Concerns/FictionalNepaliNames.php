<?php

declare(strict_types=1);

namespace Database\Factories\Concerns;

/**
 * Common given names and surnames combined at random to produce FICTIONAL
 * people for local demos and tests. No real personal data is used.
 */
final class FictionalNepaliNames
{
    public const array FIRST = [
        'Aarati', 'Aashish', 'Anisha', 'Bibek', 'Bimala', 'Bishal', 'Deepa', 'Dipesh',
        'Gita', 'Hari', 'Kabita', 'Kiran', 'Manisha', 'Nabin', 'Nirmala', 'Pooja',
        'Prakash', 'Rabin', 'Ram', 'Rojina', 'Sabin', 'Sarita', 'Sita', 'Sujan',
        'Sunita', 'Suman', 'Trishna', 'Ujjwal',
    ];

    public const array LAST = [
        'Adhikari', 'Basnet', 'Bhandari', 'Gurung', 'KC', 'Karki', 'Lama', 'Magar',
        'Maharjan', 'Pandey', 'Poudel', 'Rai', 'Shakya', 'Sharma', 'Shrestha', 'Tamang',
        'Thapa', 'Tuladhar',
    ];
}
