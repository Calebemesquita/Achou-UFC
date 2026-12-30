-- Optional development fixtures. Never run this seed in production.
-- Sample accounts use stable emails and can be loaded repeatedly.

BEGIN;

CREATE EXTENSION IF NOT EXISTS pgcrypto;

INSERT INTO usuario (nome, email, senha, role, email_verificado_em) VALUES
    ('Administrador Local', 'admin@ufc.br', crypt('Admin@123', gen_salt('bf', 12)), 'admin', NOW()),
    ('Aluno Teste', 'aluno@alu.ufc.br', crypt('Aluno@123', gen_salt('bf', 12)), 'aluno', NOW()),
    ('Maria Silva', 'maria@alu.ufc.br', crypt('Aluno@123', gen_salt('bf', 12)), 'aluno', NOW()),
    ('Joao Ferreira', 'joao@alu.ufc.br', crypt('Aluno@123', gen_salt('bf', 12)), 'aluno', NOW())
ON CONFLICT (email) DO UPDATE SET
    nome = EXCLUDED.nome,
    senha = EXCLUDED.senha,
    role = EXCLUDED.role,
    email_verificado_em = COALESCE(usuario.email_verificado_em, EXCLUDED.email_verificado_em);

INSERT INTO administracao (id, siap)
SELECT usuario.id, COALESCE((SELECT MAX(siap) + 1 FROM administracao), 123456)
FROM usuario
WHERE email = 'admin@ufc.br'
ON CONFLICT (id) DO NOTHING;

INSERT INTO aluno (aluno_id, matricula)
SELECT usuario.id,
       CASE
           WHEN EXISTS (
               SELECT 1
               FROM aluno existing_student
               WHERE existing_student.matricula = sample.matricula
                 AND existing_student.aluno_id <> usuario.id
           )
               THEN '999' || LPAD(usuario.id::text, 9, '0')
           ELSE sample.matricula
       END
FROM (VALUES
    ('aluno@alu.ufc.br', '399876543'),
    ('maria@alu.ufc.br', '399812001'),
    ('joao@alu.ufc.br', '399800042')
) AS sample(email, matricula)
JOIN usuario ON usuario.email = sample.email
ON CONFLICT (aluno_id) DO NOTHING;

WITH sample_items (titulo, descricao, dias_antes, nome_local, nome_categoria, status) AS (
    VALUES
        ('Chave com chaveiro de urso',
         'Chave simples com chaveiro de pelúcia de urso marrom. Encontrada no corredor do Bloco 1 perto da sala 102.',
         1, 'Bloco 1', 'Chaves', 'disponivel'),
        ('Molho de chaves — 3 chaves',
         'Três chaves num argolão de metal. Uma delas tem fita adesiva verde na ponta. Encontrado embaixo de uma cadeira.',
         5, 'Bloco 2', 'Chaves', 'disponivel'),
        ('Garrafa Stanley cinza 1L',
         'Garrafa térmica Stanley na cor cinza chumbo, capacidade 1 litro. Tem um adesivo de banda de rock na lateral.',
         2, 'Biblioteca', 'Garrafas', 'disponivel'),
        ('Garrafa squeeze rosa',
         'Squeeze plástico rosinha com marca d''água no interior. Tampinha branca. Encontrada no Restaurante Universitário.',
         8, 'Restaurante Universitario', 'Garrafas', 'em_analise'),
        ('Carteira de identidade — João P.',
         'RG em nome de João Paulo, emitido pela SSP-CE. Encontrado na quadra após as aulas de educação física.',
         3, 'Quadra', 'Documentos', 'disponivel'),
        ('Cartão universitário UFC',
         'Cartão de identificação estudantil da UFC. Nome ilegível — cartão desgastado. Foto visível no cartão.',
         10, 'Recepcao', 'Documentos', 'devolvido'),
        ('CNH vencida com outros documentos',
         'Carteira com CNH vencida, um cartão de crédito bloqueado e foto de família. Sem dinheiro. Achado na Biblioteca.',
         4, 'Biblioteca', 'Documentos', 'disponivel'),
        ('Fone de ouvido JBL preto',
         'Fone over-ear JBL preto, sem fio, com case de carregamento. Case tem um adesivo de dinossauro verde.',
         1, 'Bloco 1', 'Eletronicos', 'disponivel'),
        ('Carregador USB-C branco 65W',
         'Carregador de notebook USB-C de 65W, marca genérica, cor branca. Cabo ainda enrolado com elástico.',
         6, 'Bloco 2', 'Eletronicos', 'disponivel'),
        ('Mouse sem fio Logitech',
         'Mouse sem fio Logitech M190 na cor azul. Sem pilha. Encontrado em cima de uma mesa na Biblioteca.',
         12, 'Biblioteca', 'Eletronicos', 'arquivado'),
        ('Fio de carregador iPhone entrelaçado',
         'Cabo Lightning branco enrolado. Conector um pouco dobrado mas funciona. Achado na Recepção.',
         2, 'Recepcao', 'Eletronicos', 'disponivel'),
        ('Mochila preta com patch de guitarra',
         'Mochila escolar preta com patch bordado de guitarra elétrica na frente. Contém caderno e estojo vazios.',
         3, 'Bloco 2', 'Bolsas', 'disponivel'),
        ('Necessaire transparente',
         'Necessaire de plástico transparente com zíper azul. Contém protetor solar, batom e fone de ouvido com fio.',
         7, 'Restaurante Universitario', 'Bolsas', 'em_analise'),
        ('Livro "Clean Code" — Robert C. Martin',
         'Livro técnico de programação em bom estado. Nome "Lucas" escrito a caneta na primeira página.',
         9, 'Biblioteca', 'Livros', 'disponivel'),
        ('Apostila de Cálculo II — folhas soltas',
         'Conjunto de folhas A4 impressas frente e verso, preso com clipe. Cobre até integral dupla.',
         4, 'Bloco 1', 'Livros', 'disponivel'),
        ('Guarda-chuva dobrável azul marinho',
         'Guarda-chuva compacto dobrável, cor azul marinho com detalhes cinza. Alça de borracha preta.',
         1, 'Recepcao', 'Outros', 'disponivel'),
        ('Óculos de grau — armação vinho',
         'Óculos de grau com lente de aumento, armação vinho escuro. Sem estojo. Grau não identificado.',
         5, 'Bloco 1', 'Outros', 'disponivel'),
        ('Copo térmico do Corinthians',
         'Copo térmico com estampa do Corinthians, cor preta e branca, capacidade 500ml. Tampa de rosca.',
         15, 'Restaurante Universitario', 'Outros', 'devolvido')
), admin_user AS (
    SELECT id
    FROM usuario
    WHERE email = 'admin@ufc.br'
)
INSERT INTO item_perdido (
    titulo,
    descricao,
    data_encontrado,
    foto_url,
    local_id,
    categoria_id,
    registrado_por,
    status
)
SELECT sample.titulo,
       sample.descricao,
       CURRENT_DATE - sample.dias_antes,
       NULL,
       local.id,
       categoria.id,
       admin_user.id,
       sample.status
FROM sample_items sample
CROSS JOIN admin_user
JOIN local ON local.nome_local = sample.nome_local
JOIN categoria ON categoria.nome = sample.nome_categoria
WHERE NOT EXISTS (
    SELECT 1
    FROM item_perdido existing_item
    WHERE existing_item.titulo = sample.titulo
      AND existing_item.registrado_por = admin_user.id
);

WITH sample_claims (titulo_item, email_aluno, status, horas_atras) AS (
    VALUES
        ('Garrafa squeeze rosa', 'aluno@alu.ufc.br', 'pendente', 24),
        ('Necessaire transparente', 'maria@alu.ufc.br', 'pendente', 3),
        ('Cartão universitário UFC', 'aluno@alu.ufc.br', 'aprovado', 216),
        ('Mouse sem fio Logitech', 'joao@alu.ufc.br', 'recusado', 264),
        ('Copo térmico do Corinthians', 'maria@alu.ufc.br', 'aprovado', 336)
)
INSERT INTO reivindicacao (status_reivindicacao, data_solicitacao, item_id, aluno_id)
SELECT sample.status,
       NOW() - sample.horas_atras * INTERVAL '1 hour',
       item.id,
       aluno.aluno_id
FROM sample_claims sample
JOIN item_perdido item
    ON item.titulo = sample.titulo_item
   AND item.registrado_por = (SELECT id FROM usuario WHERE email = 'admin@ufc.br')
JOIN usuario ON usuario.email = sample.email_aluno
JOIN aluno ON aluno.aluno_id = usuario.id
WHERE NOT EXISTS (
    SELECT 1
    FROM reivindicacao existing_claim
    WHERE existing_claim.item_id = item.id
      AND existing_claim.aluno_id = aluno.aluno_id
      AND existing_claim.status_reivindicacao = sample.status
);

COMMIT;
