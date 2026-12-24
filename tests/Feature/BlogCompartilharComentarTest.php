<?php

use App\Jobs\NotifyNewBlogCommentJob;
use App\Models\BlogComment;
use App\Models\Post;
use App\Models\PostShare;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;

/**
 * Blog público: botões de compartilhar (com contagem por rede) e comentários
 * dos leitores, que só aparecem depois de aprovados no Super Admin.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function bcPost(bool $published = true): Post
{
    return Post::create([
        'title' => 'Como prestar contas de um convênio', 'slug' => 'prestar-contas-' . uniqid(),
        'content' => '<p>Conteúdo do artigo.</p>', 'is_published' => $published, 'published_at' => now()->subDay(),
    ]);
}

function bcAdmin(): User
{
    $u = User::factory()->create(['role' => 'super_admin', 'two_factor_confirmed_at' => now()]);
    session(['2fa_verified' => true]);
    return $u;
}

function bcForm(array $extra = []): array
{
    return array_merge([
        'name' => 'Maria Exemplo', 'email' => 'maria@exemplo.org', 'organization' => 'Associação Exemplo',
        'body' => 'Ótimo artigo, vamos aplicar na nossa prestação de contas.', 'consent' => '1',
        'started_at' => Crypt::encryptString((string) (time() - 20)), 'website' => '',
    ], $extra);
}

it('a página do artigo mostra os botões de compartilhar e o formulário de comentário', function () {
    $post = bcPost();

    $this->get(route('public.blog.show', $post->slug))->assertOk()
        ->assertSee('Compartilhe:')
        ->assertSee('api.whatsapp.com/send', false)
        ->assertSee('facebook.com/sharer', false)
        ->assertSee('linkedin.com/sharing', false)
        ->assertSee('Copiar link')
        ->assertSee('Deixe seu comentário')
        ->assertSee(route('public.blog.share', $post->slug), false);
});

it('só comentários aprovados aparecem, com a resposta da equipe e sem o e-mail', function () {
    $post = bcPost();
    BlogComment::create(['post_id' => $post->id, 'name' => 'Ana Aprovada', 'email' => 'ana@segredo.org', 'body' => 'Comentário aprovado',
        'status' => 'approved', 'admin_reply' => 'Obrigado, Ana!']);
    BlogComment::create(['post_id' => $post->id, 'name' => 'Paulo Pendente', 'email' => 'paulo@x.org', 'body' => 'Comentário pendente', 'status' => 'pending']);
    BlogComment::create(['post_id' => $post->id, 'name' => 'Rui Recusado', 'email' => 'rui@x.org', 'body' => 'Spam recusado', 'status' => 'rejected']);

    $this->get(route('public.blog.show', $post->slug))->assertOk()
        ->assertSee('1 comentário')
        ->assertSee('Ana Aprovada')->assertSee('Comentário aprovado')
        ->assertSee('Resposta da Equipe Vivensi')->assertSee('Obrigado, Ana!')
        ->assertDontSee('Comentário pendente')->assertDontSee('Spam recusado')
        ->assertDontSee('ana@segredo.org');
});

it('o leitor envia um comentário: fica pendente e a equipe é avisada', function () {
    Bus::fake([NotifyNewBlogCommentJob::class]);
    $post = bcPost();

    $this->post(route('public.blog.comment', $post->slug), bcForm())
        ->assertRedirect(route('public.blog.show', $post->slug) . '#comentarios')
        ->assertSessionHas('comment_success');

    $c = BlogComment::first();
    expect($c)->not->toBeNull()
        ->and($c->status)->toBe('pending')
        ->and($c->name)->toBe('Maria Exemplo')
        ->and($c->organization)->toBe('Associação Exemplo')
        ->and($c->ip_hash)->toHaveLength(64);
    Bus::assertDispatched(NotifyNewBlogCommentJob::class);

    // Pendente não aparece ainda
    $this->get(route('public.blog.show', $post->slug))->assertDontSee('vamos aplicar na nossa prestação');
});

it('robôs não deixam comentário: campo invisível preenchido ou envio rápido demais', function () {
    Bus::fake();
    $post = bcPost();

    $this->post(route('public.blog.comment', $post->slug), bcForm(['website' => 'http://spam.example']))->assertSessionHas('comment_success');
    $this->post(route('public.blog.comment', $post->slug), bcForm(['started_at' => Crypt::encryptString((string) time())]))->assertSessionHas('comment_success');
    $this->post(route('public.blog.comment', $post->slug), bcForm(['started_at' => 'falso']))->assertSessionHas('comment_success');

    expect(BlogComment::count())->toBe(0);
    Bus::assertNotDispatched(NotifyNewBlogCommentJob::class);
});

it('exige nome, e-mail válido, comentário e o aceite de privacidade', function () {
    $post = bcPost();

    $this->post(route('public.blog.comment', $post->slug), bcForm(['consent' => null]))->assertSessionHasErrors('consent');
    $this->post(route('public.blog.comment', $post->slug), bcForm(['email' => 'nao-e-email']))->assertSessionHasErrors('email');
    $this->post(route('public.blog.comment', $post->slug), bcForm(['body' => '']))->assertSessionHasErrors('body');
    $this->post(route('public.blog.comment', $post->slug), bcForm(['name' => '']))->assertSessionHasErrors('name');
    expect(BlogComment::count())->toBe(0);
});

it('o mesmo comentário enviado duas vezes não duplica', function () {
    Bus::fake();
    $post = bcPost();
    $this->post(route('public.blog.comment', $post->slug), bcForm());
    $this->post(route('public.blog.comment', $post->slug), bcForm());
    expect(BlogComment::count())->toBe(1);
});

it('HTML no comentário não vira código na página', function () {
    $post = bcPost();
    BlogComment::create(['post_id' => $post->id, 'name' => 'Teste', 'email' => 't@x.org',
        'body' => '<script>alert(1)</script> texto', 'status' => 'approved']);

    $this->get(route('public.blog.show', $post->slug))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('não aceita comentário nem compartilhamento em post não publicado', function () {
    $post = bcPost(false);
    $this->post(route('public.blog.comment', $post->slug), bcForm())->assertNotFound();
    $this->post(route('public.blog.share', $post->slug), ['network' => 'whatsapp'])->assertNotFound();
});

it('conta o compartilhamento por rede e recusa rede desconhecida', function () {
    $post = bcPost();

    $this->post(route('public.blog.share', $post->slug), ['network' => 'whatsapp'])->assertOk()->assertJson(['ok' => true]);
    $this->post(route('public.blog.share', $post->slug), ['network' => 'copy'])->assertOk();
    $this->post(route('public.blog.share', $post->slug), ['network' => 'orkut'])->assertStatus(422);

    expect(PostShare::where('post_id', $post->id)->pluck('network')->sort()->values()->all())->toBe(['copy', 'whatsapp']);
});

it('o Super Admin aprova, responde, recusa e exclui comentários', function () {
    $admin = bcAdmin();
    $post = bcPost();
    $c = BlogComment::create(['post_id' => $post->id, 'name' => 'Leitor', 'email' => 'l@x.org', 'body' => 'Dúvida sobre o MROSC', 'status' => 'pending']);

    $this->actingAs($admin)->get(route('admin.blog.comments.index'))->assertOk()
        ->assertSee('Dúvida sobre o MROSC')->assertSee('l@x.org')->assertSee('Aguardando aprovação');

    $this->actingAs($admin)->post(route('admin.blog.comments.approve', $c))->assertSessionHas('success');
    expect($c->fresh()->status)->toBe('approved')->and($c->fresh()->approved_at)->not->toBeNull();

    $this->actingAs($admin)->post(route('admin.blog.comments.reject', $c));
    expect($c->fresh()->status)->toBe('rejected');

    // Responder aprova
    $this->actingAs($admin)->post(route('admin.blog.comments.reply', $c), ['admin_reply' => 'Boa pergunta! Escrevemos sobre isso aqui.']);
    expect($c->fresh()->status)->toBe('approved')->and($c->fresh()->admin_reply)->toBe('Boa pergunta! Escrevemos sobre isso aqui.');

    $this->actingAs($admin)->delete(route('admin.blog.comments.destroy', $c));
    expect(BlogComment::find($c->id))->toBeNull();
});

it('quem não é Super Admin não modera comentários', function () {
    $post = bcPost();
    $c = BlogComment::create(['post_id' => $post->id, 'name' => 'Leitor', 'email' => 'l@x.org', 'body' => 'Oi', 'status' => 'pending']);
    $ngo = User::factory()->create(['role' => 'ngo']);

    $this->actingAs($ngo)->post(route('admin.blog.comments.approve', $c));
    expect($c->fresh()->status)->toBe('pending');
});

it('Blog CMS mostra os pendentes e as métricas mostram compartilhamentos e comentários', function () {
    $admin = bcAdmin();
    $post = bcPost();
    BlogComment::create(['post_id' => $post->id, 'name' => 'A', 'email' => 'a@x.org', 'body' => 'Aguardando', 'status' => 'pending']);
    BlogComment::create(['post_id' => $post->id, 'name' => 'B', 'email' => 'b@x.org', 'body' => 'Aprovado', 'status' => 'approved']);
    PostShare::create(['post_id' => $post->id, 'network' => 'whatsapp']);
    PostShare::create(['post_id' => $post->id, 'network' => 'whatsapp']);
    PostShare::create(['post_id' => $post->id, 'network' => 'linkedin']);

    $this->actingAs($admin)->get(route('admin.blog.index'))->assertOk()->assertSee('Comentários');

    $this->actingAs($admin)->get(route('admin.blog.metrics'))->assertOk()
        ->assertSee('Compartilhamentos')->assertSee('WhatsApp: 2')->assertSee('LinkedIn: 1')->assertSee('moderar comentários');
});
