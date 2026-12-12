<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/**
 * Isolated SQLite or explicitly enabled MariaDB sandbox event journal.
 * Uses transaction serialization and key uniqueness; no XC_VM schema changes.
 * The account/operator arguments come from a trusted calling application;
 * this class alone is not an authentication or authorization endpoint.
 * @license AGPL-3.0-only
 */
final class SandboxBusinessStore {
    private readonly bool $mariaDb;
    public function __construct(private readonly \PDO $pdo) {
        $driver=$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
        $this->mariaDb=$driver==='mysql';
        if($this->mariaDb){
            if(getenv('XCVM_IPTV_BILLING_MARIADB_SANDBOX',true)!=='1')
                throw new \InvalidArgumentException('MariaDB sandbox disabled');
            $dbName=$pdo->query('SELECT DATABASE()')->fetchColumn();
            if(!is_string($dbName)||!preg_match('/^xcvm_iptv_sandbox_[a-zA-Z0-9_]{1,40}$/D',$dbName))
                throw new \InvalidArgumentException('Separate MariaDB sandbox database required');
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES,false);
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }elseif($driver==='sqlite'){
            $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=10000;');
        }else throw new \InvalidArgumentException('Unsupported sandbox driver');
    }

    public function install():void {
        if($this->mariaDb){
            $schema=file_get_contents(__DIR__.'/sandbox_mariadb.sql');
            if($schema===false)throw new \RuntimeException('Missing MariaDB sandbox schema');
            foreach(explode(';',$schema) as $statement)if(trim($statement)!=='')$this->pdo->exec($statement);
            return;
        }
        $this->pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS sandbox_plans(id TEXT PRIMARY KEY, payload TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS sandbox_subscriptions(id TEXT PRIMARY KEY, account_id TEXT NOT NULL, plan_id TEXT NOT NULL REFERENCES sandbox_plans(id));
CREATE TABLE IF NOT EXISTS sandbox_commands(seq INTEGER PRIMARY KEY AUTOINCREMENT, subscription_id TEXT NOT NULL REFERENCES sandbox_subscriptions(id), kind TEXT NOT NULL, event_id TEXT UNIQUE, payload TEXT NOT NULL);
CREATE INDEX IF NOT EXISTS sandbox_commands_subscription ON sandbox_commands(subscription_id, seq);
CREATE TABLE IF NOT EXISTS sandbox_claims(kind TEXT NOT NULL, identifier TEXT NOT NULL, subscription_id TEXT NOT NULL REFERENCES sandbox_subscriptions(id), PRIMARY KEY(kind,identifier));
CREATE TABLE IF NOT EXISTS sandbox_tickets(id TEXT PRIMARY KEY, subscription_id TEXT NOT NULL REFERENCES sandbox_subscriptions(id), subject TEXT NOT NULL, message TEXT NOT NULL, status TEXT NOT NULL CHECK(status IN ('open','in-progress','resolved')), created_at INTEGER NOT NULL);
SQL);
    }

    public function addPlan(array $plan):void {
        new SandboxSubscriptionLedger([$plan]);
        // Persist only fields used by model.
        $plan=array_intersect_key($plan,array_fill_keys(['id','priceMinor','currency','durationSeconds'],true));
        $this->exec('INSERT INTO sandbox_plans(id,payload) VALUES(?,?)',[$plan['id'],self::json($plan)]);
    }

    public function openSubscription(string $account,string $subscription,string $plan):void {
        self::identifier($account);self::identifier($subscription);self::identifier($plan);
        $this->exec('INSERT INTO sandbox_subscriptions(id,account_id,plan_id) VALUES(?,?,?)',[$subscription,$account,$plan]);
    }

    public function recordSignedEvent(string $raw,string $signature,string $secret,int $now):bool {
        return $this->recordNormalized(SandboxWebhookVerifier::verify($raw,$signature,$secret,$now));
    }

    public function recordStripeSandboxEvent(string $raw,string $signature,string $secret,int $now,array $invoiceBindings,array $paymentIntentBindings):bool {
        return $this->recordNormalized(StripeSandboxEventAdapter::normalize($raw,$signature,$secret,$now,$invoiceBindings,$paymentIntentBindings));
    }

    private function recordNormalized(array $e):bool {
        return $this->transaction(function()use($e):bool{
            $sub=$e['subscriptionId']??'';$event=$e['eventId']??'';
            self::identifier($sub);self::identifier($event);
            $this->lockSubscription($sub);
            $existing=$this->one('SELECT subscription_id FROM sandbox_commands WHERE event_id=?',[$event]);
            if($existing!==null&&$existing['subscription_id']!==$sub)throw new \InvalidArgumentException('Conflicting global event ID');
            $ledger=$this->rebuild($sub);
            $changed=$ledger->applyVerifiedSandboxEvent($e);
            if($existing!==null)return $changed;
            if($e['type']==='payment-confirmed')$this->claim('invoice',$e['invoiceId'],$sub);
            elseif($e['type']==='refund-confirmed'){
                $this->claim('invoice',$e['invoiceId'],$sub);
                $this->claim('refund',$e['refundId'],$sub);
            }
            $this->exec('INSERT INTO sandbox_commands(subscription_id,kind,event_id,payload) VALUES(?,?,?,?)',
                [$sub,'event',$event,self::json($e)]);
            return $changed;
        });
    }

    public function cancelAtPeriodEnd(string $account,string $sub,bool $cancel=true):void {
        $this->transaction(function()use($account,$sub,$cancel):void{
            $this->lockSubscription($sub);
            $this->requireOwner($account,$sub);
            $this->exec('INSERT INTO sandbox_commands(subscription_id,kind,event_id,payload) VALUES(?,?,NULL,?)',
                [$sub,'cancel',self::json(['cancel'=>$cancel])]);
        });
    }

    public function customerSummary(string $account,string $sub,int $now):array {
        return $this->transaction(function()use($account,$sub,$now):array{
            $this->requireOwner($account,$sub);
            $summary=$this->rebuild($sub)->summary($sub,$now);
            $summary['tickets']=$this->all('SELECT id,subject,status,created_at FROM sandbox_tickets WHERE subscription_id=? ORDER BY created_at,id',[$sub]);
            return $summary;
        },false);
    }

    /** Derive all subscriptions from an already authorized account, never a client-selected account ID. */
    public function customerSubscriptions(string $account,int $now):array {
        self::identifier($account);
        return $this->transaction(function()use($account,$now):array{
            $out=[];
            foreach($this->all('SELECT id FROM sandbox_subscriptions WHERE account_id=? ORDER BY id',[$account]) as $row){
                $sub=$row['id'];
                $s=$this->rebuild($sub)->summary($sub,$now);
                $s['tickets']=$this->all('SELECT id,subject,status,created_at FROM sandbox_tickets WHERE subscription_id=? ORDER BY created_at,id',[$sub]);
                $out[]=$s;
            }
            return $out;
        },false);
    }

    public function openTicket(string $account,string $sub,string $ticket,string $subject,string $message,int $now):void {
        self::identifier($ticket);
        if(trim($subject)===''||strlen($subject)>160||trim($message)===''||strlen($message)>2000||$now<0)
            throw new \InvalidArgumentException('Invalid support ticket');
        $this->requireOwner($account,$sub);
        $this->exec('INSERT INTO sandbox_tickets(id,subscription_id,subject,message,status,created_at) VALUES(?,?,?,?,?,?)',
            [$ticket,$sub,$subject,$message,'open',$now]);
    }

    public function setTicketStatus(string $ticket,string $status,bool $operatorAuthorized):void {
        if(!$operatorAuthorized)throw new \InvalidArgumentException('Operator permission required');
        if(!in_array($status,['open','in-progress','resolved'],true))throw new \InvalidArgumentException('Invalid support status');
        if($this->exec('UPDATE sandbox_tickets SET status=? WHERE id=?',[$status,$ticket])===0&&
            $this->one('SELECT id FROM sandbox_tickets WHERE id=?',[$ticket])===null)throw new \InvalidArgumentException('Unknown ticket');
    }

    public function customerTicket(string $account,string $sub,string $ticket):array {
        $this->requireOwner($account,$sub);
        $row=$this->one('SELECT id,subject,message,status,created_at FROM sandbox_tickets WHERE id=? AND subscription_id=?',[$ticket,$sub]);
        if($row===null)throw new \InvalidArgumentException('Ticket unavailable');
        return $row;
    }

    /** Scoped operator queue for a future CRM adapter; no network calls. */
    public function supportQueue(bool $operatorAuthorized):array {
        if(!$operatorAuthorized)throw new \InvalidArgumentException('Operator permission required');
        return $this->all("SELECT id,subscription_id,subject,status,created_at FROM sandbox_tickets ORDER BY CASE status WHEN 'open' THEN 0 WHEN 'in-progress' THEN 1 ELSE 2 END,created_at,id");
    }

    /** Lifetime cash/refund summaries separated by currency; costs are estimates. */
    public function businessReport(bool $operatorAuthorized,int $now,array $estimatedCostsMinor=[]):array {
        if(!$operatorAuthorized||$now<0)throw new \InvalidArgumentException('Operator permission required');
        foreach($estimatedCostsMinor as $currency=>$cost)if(!preg_match('/^[A-Z]{3}$/D',(string)$currency)||!is_int($cost)||$cost<0)
            throw new \InvalidArgumentException('Invalid estimated cost');
        return $this->transaction(function()use($now,$estimatedCostsMinor):array{
            $totals=[];$active=0;$count=0;
            foreach($this->all('SELECT id FROM sandbox_subscriptions ORDER BY id') as $row){
                $s=$this->rebuild($row['id'])->summary($row['id'],$now);++$count;
                if($s['status']==='active')++$active;
                foreach($s['invoices'] as $i){
                    $k=$i['currency'];
                    if(!isset($totals[$k]))$totals[$k]=['collectedMinor'=>0,'refundsMinor'=>0,'invoiceCount'=>0];
                    $totals[$k]['collectedMinor']+=$i['amountMinor'];$totals[$k]['refundsMinor']+=$i['refundedMinor'];++$totals[$k]['invoiceCount'];
                }
            }
            foreach($totals as $currency=>&$r){
                $r['netCashMinor']=$r['collectedMinor']-$r['refundsMinor'];
                $r['estimatedCostMinor']=$estimatedCostsMinor[$currency]??null;
                $r['estimatedContributionMinor']=$r['estimatedCostMinor']===null?null:$r['netCashMinor']-$r['estimatedCostMinor'];
            }
            unset($r);ksort($totals);
            return ['mode'=>'sandbox','asOf'=>$now,'subscriptions'=>$count,'activeSubscriptions'=>$active,'currencies'=>$totals,
                'scope'=>'lifetime recorded cash and refunds, estimated contribution not accounting profit'];
        },false);
    }

    private function claim(string $kind,string $id,string $sub):void {
        self::identifier($id);
        $row=$this->one('SELECT subscription_id FROM sandbox_claims WHERE kind=? AND identifier=?',[$kind,$id]);
        if($row!==null){
            if($row['subscription_id']!==$sub)throw new \InvalidArgumentException('Conflicting global '.$kind.' identifier');
            return;
        }
        $this->exec('INSERT INTO sandbox_claims(kind,identifier,subscription_id) VALUES(?,?,?)',[$kind,$id,$sub]);
    }

    private function rebuild(string $sub):SandboxSubscriptionLedger {
        $r=$this->one('SELECT s.plan_id,p.payload FROM sandbox_subscriptions s JOIN sandbox_plans p ON p.id=s.plan_id WHERE s.id=?',[$sub]);
        if($r===null)throw new \InvalidArgumentException('Unknown subscription');
        $ledger=new SandboxSubscriptionLedger([json_decode($r['payload'],true,64,JSON_THROW_ON_ERROR)]);
        $ledger->open($sub,$r['plan_id']);
        foreach($this->all('SELECT kind,payload FROM sandbox_commands WHERE subscription_id=? ORDER BY seq',[$sub]) as $cmd){
            $payload=json_decode($cmd['payload'],true,64,JSON_THROW_ON_ERROR);
            if($cmd['kind']==='cancel')$ledger->cancelAtPeriodEnd($sub,$payload['cancel']);
            else $ledger->applyVerifiedSandboxEvent($payload);
        }
        return $ledger;
    }
    private function requireOwner(string $account,string $sub):void {
        self::identifier($account);self::identifier($sub);
        if($this->one('SELECT id FROM sandbox_subscriptions WHERE id=? AND account_id=?',[$sub,$account])===null)
            throw new \InvalidArgumentException('Subscription unavailable');
    }
    private function lockSubscription(string $sub):void {
        if(!$this->mariaDb)return;
        if($this->one('SELECT id FROM sandbox_subscriptions WHERE id=? FOR UPDATE',[$sub])===null)
            throw new \InvalidArgumentException('Unknown subscription');
    }
    private function transaction(callable $fn,bool $write=true):mixed {
        if($this->mariaDb){
            $this->pdo->beginTransaction();
            try{$r=$fn();$this->pdo->commit();return $r;}
            catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        }
        $this->pdo->exec($write?'BEGIN IMMEDIATE':'BEGIN');
        try{$r=$fn();$this->pdo->exec('COMMIT');return $r;}
        catch(\Throwable $e){$this->pdo->exec('ROLLBACK');throw $e;}
    }
    private function exec(string $sql,array $args):int{$s=$this->pdo->prepare($sql);$s->execute($args);return $s->rowCount();}
    private function one(string $sql,array $args):?array{$s=$this->pdo->prepare($sql);$s->execute($args);$r=$s->fetch(\PDO::FETCH_ASSOC);return $r===false?null:$r;}
    private function all(string $sql,array $args=[]):array{$s=$this->pdo->prepare($sql);$s->execute($args);return $s->fetchAll(\PDO::FETCH_ASSOC);}
    private static function json(array $value):string{return json_encode($value,JSON_THROW_ON_ERROR);}
    private static function identifier(mixed $id):void{if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,96}$/D',$id))throw new \InvalidArgumentException('Invalid identifier');}
}
