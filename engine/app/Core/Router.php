<?php
namespace Town\Core;

final class Router
{
    /** @var list<array{string,string,array}> */
    private array $routes = [];

    /** Path parts: {id} is a number, {name} is anything without a slash. */
    public function add(string $methods, string $path, array $to): self
    {
        $re = preg_replace_callback('/\{(\w+)\}/', fn ($m) => "(?<$m[1]>" . ($m[1] === 'id' || str_ends_with($m[1], '_id') ? '\d{1,10}' : '[^/]{1,120}') . ')', $path);
        foreach (explode('|', $methods) as $m) $this->routes[] = [$m, "#^$re$#uD", $to];
        return $this;
    }

    /** @return array{array,array<string,string>} */
    public function find(string $method, string $path): array
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        $other = false;
        foreach ($this->routes as [$m, $re, $to]) {
            if (!preg_match($re, $path, $hit)) continue;
            if ($m === $method) return [$to, array_filter($hit, 'is_string', ARRAY_FILTER_USE_KEY)];
            $other = true;
        }
        throw $other ? new HttpError(405, 'This page cannot be opened directly.') : new HttpError(404, 'This page does not exist.');
    }
}
