<?php

require_once 'tests/units/Base.php';

use Kanboard\Plugin\Kensho\Model\KenshoAiModel;
use Kanboard\Plugin\Kensho\Model\KenshoAiUnavailable;
use KanboardTests\units\Base;

require_once __DIR__ . '/AiQuotaFixture.php';

/** Every Kensho AI call picks its model through ProviderRegistry::resolve(), never from the raw post. */
class AiRoutingTest extends Base
{
    use AiQuotaFixture;

    private $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInForAi();
        $this->registry = new class {
            public array $resolved = [];
            public array $used = [];
            public string $answer = 'routed';
            public function resolve(string $feature, ?int $projectId = null, ?string $pick = null): string
            {
                $this->resolved[] = [$feature, $projectId, $pick];
                return $this->answer;
            }
            public function structured(array $m, string $s, ?string $p = null): array { $this->used[] = $p; return []; }
        };
    }

    private function model(): KenshoAiModel
    {
        return new class($this->container, $this->registry) extends KenshoAiModel {
            public function __construct($c, private $stub) { parent::__construct($c); }
            protected function getRegistry() { return $this->stub; }
        };
    }

    public function testClarifyResolvesThePostedPickAndUsesTheResolvedId(): void
    {
        $this->model()->clarifyGoals('Health', 'move more', 'posted-raw');
        $this->assertSame([['kensho.clarify', null, 'posted-raw']], $this->registry->resolved);
        $this->assertSame(['routed'], $this->registry->used);
    }

    public function testProposeAndReflectResolveTheirOwnFeature(): void
    {
        $model = $this->model();
        $model->proposeAreas(['dimensions' => []], 'a');
        $model->reflect([], [], 'b');
        $this->assertSame([['kensho.propose', null, 'a'], ['kensho.reflect', null, 'b']], $this->registry->resolved);
    }

    public function testEveryFeatureIsAttributedWithNoProject(): void
    {
        // AiConnector 1.7+: like the real one, withAttribution() returns a CLONE carrying the
        // attribution; structured() records the attribution it runs with into $seen, shared by
        // every clone. A discarded clone shows up as null.
        $this->registry = new class {
            public \ArrayObject $seen;
            public \ArrayObject $used;
            private ?array $attribution = null;
            public function __construct() { $this->seen = new \ArrayObject(); $this->used = new \ArrayObject(); }
            public function resolve(string $feature, ?int $projectId = null, ?string $pick = null): string { return 'routed'; }
            public function withAttribution(array $a): static { $c = clone $this; $c->attribution = $a; return $c; }
            public function structured(array $m, string $s, ?string $p = null): array { $this->seen[] = $this->attribution; $this->used[] = $p; return []; }
        };
        $model = $this->model();
        $model->proposeAreas(['dimensions' => []], 'a');
        $model->clarifyGoals('Health', 'move more', 'b');
        $model->reflect([], [], 'c');
        $this->assertSame([
            ['feature' => 'kensho.propose', 'project_id' => null],
            ['feature' => 'kensho.clarify', 'project_id' => null],
            ['feature' => 'kensho.reflect', 'project_id' => null],
        ], $this->registry->seen->getArrayCopy(), 'structured() ran on the attributed clone');
        $this->assertSame(['routed', 'routed', 'routed'], $this->registry->used->getArrayCopy());
        $features = $this->container['db']->table(\Kanboard\Plugin\AiConnector\Model\AiQuota::TABLE)->findAllByColumn('feature');
        $this->assertEqualsCanonicalizing(array_column($this->registry->seen->getArrayCopy(), 'feature'), array_values(array_unique($features)), 'the same feature ids the quota saw');
    }

    public function testARegistryWithoutAttributionStillCallsStructured(): void
    {
        // AiConnector 1.4–1.6: the setUp stub has no withAttribution(); structured() is called as before.
        $this->assertFalse(method_exists($this->registry, 'withAttribution'));
        $model = $this->model();
        $model->proposeAreas(['dimensions' => []], 'a');
        $model->clarifyGoals('Health', 'move more', 'b');
        $model->reflect([], [], 'c');
        $this->assertSame(['routed', 'routed', 'routed'], $this->registry->used);
    }

    public function testNothingReadyMeansNoCallAndNoQuotaSpend(): void
    {
        $this->registry->answer = '';
        try {
            $this->model()->clarifyGoals('Health', 'x', 'p');
            $this->fail('expected KenshoAiUnavailable');
        } catch (KenshoAiUnavailable $e) {
            $this->assertSame([], $this->registry->used);
            $this->assertSame(0, $this->container['db']->table(\Kanboard\Plugin\AiConnector\Model\AiQuota::TABLE)->count());
        }
    }

    public function testTheControllerPassesThePostedAiProfileAsThePickNotAsTheModel(): void
    {
        $model = $this->model();
        $controller = new class($this->container, $model) extends \Kanboard\Plugin\Kensho\Controller\KenshoController {
            public function __construct($c, private $m) { parent::__construct($c); }
            protected function isAiEnabled(): bool { return true; }
            protected function aiModel(): KenshoAiModel { return $this->m; }
        };
        $post = ['csrf_token' => $this->container['token']->getCSRFToken(), 'area_label' => 'Health', 'note' => 'x', 'ai_profile' => 'posted-raw'];
        $this->container['request'] = new \Kanboard\Core\Http\Request($this->container, [], [], $post, [], []);
        $response = $this->getMockBuilder(\Kanboard\Core\Http\Response::class)
            ->setConstructorArgs([$this->container])->onlyMethods(['json'])->getMock();
        $this->container['response'] = $response;

        $controller->clarify();

        $this->assertSame([['kensho.clarify', null, 'posted-raw']], $this->registry->resolved);
        $this->assertSame(['routed'], $this->registry->used);
    }
}
