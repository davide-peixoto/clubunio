<?php

namespace App\ClubUnio\Resources\Relations;

use Filament\Tables\Table;

class ExpensesRelationManager extends DossierRelationManager
{
    use SeasonFinanceActions;

    public function table(Table $table): Table
    {
        return \App\ClubUnio\Resources\ExpenseFields::filterTable($this->withSeasonFinanceActions(parent::table($table)),
            fn () => $this->getRelationship()->getQuery()->where('clubora.expenses.tenant_id', \Filament\Facades\Filament::getTenant()->id));
    }

    protected static string $relationship = 'expenses';

    protected static string $kind = 'expenses';

    protected static ?string $title = 'Spesen';
}
