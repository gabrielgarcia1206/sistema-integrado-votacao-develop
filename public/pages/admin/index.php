<?php
// pages/admin/index.php

require_once '../../../config/session.php';
require_once '../../../config/conexao.php';

// Se quiser ativar depois:
// verificarAdmin();

// ===============================
// BUSCAR DADOS DO BANCO
// ===============================

// 1) Lista de eleições
$eleicoes = [];
try {
    $stmtEleicoes = $conn->query("
        SELECT id_eleicao, curso, semestre, status
        FROM ELEICAO
        ORDER BY curso, semestre
    ");
    $eleicoes = $stmtEleicoes->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Erro ao buscar eleições: ' . $e->getMessage());
}

// 2) Total de alunos por turma
$totaisAlunos = [];
try {
    $stmtAlunos = $conn->query("
        SELECT curso, semestre, COUNT(*) AS total_alunos
        FROM ALUNO
        GROUP BY curso, semestre
    ");
    foreach ($stmtAlunos as $row) {
        $totaisAlunos[$row['curso'] . '-' . $row['semestre']] = (int)$row['total_alunos'];
    }
} catch (PDOException $e) {
    error_log('Erro ao buscar total de alunos: ' . $e->getMessage());
}

// 3) Candidatos deferidos
$totaisCandidatos = [];
try {
    $stmtCands = $conn->query("
        SELECT id_eleicao, COUNT(*) AS total_candidatos
        FROM CANDIDATURA
        WHERE status_validacao = 'deferido'
        GROUP BY id_eleicao
    ");
    foreach ($stmtCands as $row) {
        $totaisCandidatos[$row['id_eleicao']] = (int)$row['total_candidatos'];
    }
} catch (PDOException $e) {
    error_log('Erro ao buscar total de candidatos: ' . $e->getMessage());
}

// 4) Contagem de votos (view)
$contagensPorEleicao = [];
try {
    $stmtVotos = $conn->query("
        SELECT id_eleicao, nome_candidato, total_votos
        FROM v_contagem_votos_completa
        ORDER BY id_eleicao, total_votos DESC
    ");
    foreach ($stmtVotos as $row) {
        $id = (int)$row['id_eleicao'];
        $votos = (int)$row['total_votos'];

        if (!isset($contagensPorEleicao[$id])) {
            $contagensPorEleicao[$id] = [
                'candidatos' => [],
                'total_votos' => 0,
                'max_votos' => 0
            ];
        }

        $contagensPorEleicao[$id]['candidatos'][] = [
            'nome' => $row['nome_candidato'],
            'votos' => $votos
        ];

        $contagensPorEleicao[$id]['total_votos'] += $votos;
        if ($votos > $contagensPorEleicao[$id]['max_votos']) {
            $contagensPorEleicao[$id]['max_votos'] = $votos;
        }
    }
} catch (PDOException $e) {
    error_log('Erro ao buscar contagem de votos: ' . $e->getMessage());
}

// Traduz status
function labelStatusEleicao(string $status): string {
    return match($status) {
        'candidatura_aberta' => 'Candidaturas abertas',
        'votacao_aberta' => 'Votação aberta',
        'aguardando_finalizacao' => 'Aguardando finalização',
        'encerrada' => 'Encerrada',
        default => ucfirst($status),
    };
}
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIV - Estatísticas</title>

    <link rel="stylesheet" href="../../assets/styles/guest.css">
    <link rel="stylesheet" href="../../assets/styles/admin.css">
    <link rel="stylesheet" href="../../assets/styles/base.css">
    <link rel="stylesheet" href="../../assets/styles/fonts.css">
    <link rel="stylesheet" href="../../assets/styles/footer-site.css">
    <link rel="stylesheet" href="../../assets/styles/header-site.css">

<style>
/* ===== GRID DE CARDS ===== */
.mini-card-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px,1fr));
    gap: 22px;
    margin-top: 30px;
}
.mini-card {
    background: #fff;
    padding: 18px;
    border-radius: 12px;
    border: 1px solid #dcdcdc;
    cursor: pointer;
    text-align: center;
    transition: .2s;
}
.mini-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 18px rgba(0,0,0,.12);
}
.mini-card h3 {
    margin-bottom: 8px;
    color: #003B5C;
}
.tag-status {
    padding: 4px 12px;
    font-size: .8rem;
    border-radius: 6px;
    background: #005c6d;
    color: #fff;
}

/* ===== MODAL ===== */
.modal-visor {
    position: fixed;
    top:0; left:0;
    width:100%; height:100%;
    background: rgba(0,0,0,.6);
    display:none;
    justify-content:center;
    align-items:center;
    z-index:9999;
}
.modal-content {
    background:#fff;
    width: 520px;
    max-height: 85vh;
    overflow-y:auto;
    padding: 25px;
    border-radius: 14px;
    position: relative;
    box-shadow: 0 0 25px rgba(0,0,0,.35);
}
.modal-close {
    position:absolute;
    top:10px;
    right:15px;
    border:none;
    background:none;
    font-size: 2rem;
    cursor:pointer;
    color:#444;
}
.vote-row { margin-bottom:15px; }
.vote-bar {
    height:18px;
    border-radius:6px;
    background:#0077b6;
}
</style>
</head>

<body>
<header class="site">
    <nav class="navbar">
        <div class="logo">
            <img src="../../assets/images/fatec-ogari.png">
            <img src="../../assets/images/logo-cps.png">
        </div>

        <ul class="links">
            <li><a href="../../pages/admin/index.php" class="active">Home</a></li>
            <li><a href="../../pages/admin/inscricoes.php">Inscrições</a></li>
            <li><a href="../../pages/admin/prazos.php">Prazos</a></li>
            <li><a href="../../pages/admin/relatorios.php">Relatórios</a></li>
            <li><a href="../../pages/admin/cadastro-admin.php">Cadastro Admin</a></li>
            <li><a href="../../pages/admin/gerenciar-alunos.php">Gerenciar Alunos</a></li>
        </ul>

        <div class="actions">
            <img src="../../assets/images/user-icon.png" class="user-icon">
            <a href="../../logout.php">Sair da Conta</a>
        </div>
    </nav>
</header>

<main class="dashboard">
    <div class="container">
        <div class="title">
            <h1>Estatísticas de Votação</h1>
        </div>

        <?php if (empty($eleicoes)): ?>
            <p style="text-align:center;margin-top:40px;">Nenhuma eleição cadastrada.</p>
        <?php else: ?>
            <div class="mini-card-grid">

                <?php foreach ($eleicoes as $eleicao):
                    $id = $eleicao["id_eleicao"];
                    $turma = $eleicao["curso"] . " - " . $eleicao["semestre"] . "º";

                    $totalA = $totaisAlunos[$eleicao["curso"] . "-" . $eleicao["semestre"]] ?? 0;
                    $totalC = $totaisCandidatos[$id] ?? 0;
                    $votos  = $contagensPorEleicao[$id] ?? ["candidatos"=>[],"total_votos"=>0,"max_votos"=>0];

                    $payload = [
                        "id" => $id,
                        "turma" => $turma,
                        "status" => labelStatusEleicao($eleicao["status"]),
                        "alunos" => $totalA,
                        "candidatos" => $totalC,
                        "votos" => $votos
                    ];
                ?>

                <div class="mini-card" onclick='abrirModal(<?= json_encode($payload) ?>)'>
                    <h3><?= $turma ?></h3>
                    <p><?= $totalA ?> alunos</p>
                    <p><?= $totalC ?> candidatos</p>
                    <span class="tag-status"><?= labelStatusEleicao($eleicao['status']) ?></span>
                </div>

                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- ========== MODAL ========== -->
<div id="modal-visor" class="modal-visor">
    <div class="modal-content">
        <button class="modal-close" onclick="fecharModal()">×</button>

        <h2 id="m-turma"></h2>
        <p id="m-status"></p>

        <p><strong>Alunos:</strong> <span id="m-alunos"></span></p>
        <p><strong>Candidatos deferidos:</strong> <span id="m-candidatos"></span></p>

        <hr style="margin:15px 0;">

        <h3>Contagem de votos</h3>
        <div id="m-graficos"></div>
    </div>
</div>

<script>
function abrirModal(data){
    document.getElementById("m-turma").innerText = data.turma;
    document.getElementById("m-status").innerText = "Status: " + data.status;

    document.getElementById("m-alunos").innerText = data.alunos;
    document.getElementById("m-candidatos").innerText = data.candidatos;

    let area = document.getElementById("m-graficos");
    area.innerHTML = "";

    const max = Math.max(1, data.votos.max_votos);

    data.votos.candidatos.forEach(c => {
        let p = (c.votos / max) * 100;

        area.innerHTML += `
            <div class="vote-row">
                <strong>${c.nome}:</strong> ${c.votos} votos
                <div class="vote-bar" style="width:${p}%"></div>
            </div>
        `;
    });

    document.getElementById("modal-visor").style.display = "flex";
}

function fecharModal(){
    document.getElementById("modal-visor").style.display = "none";
}
</script>

<footer class="site">
    <div class="content">
        <img src="../../assets/images/logo-governo-do-estado-sp.png" class="logo-governo">
        <a href="../../pages/guest/sobre.php" class="btn-about">SOBRE O SISTEMA</a>
        <p>Sistema Integrado de Votação - FATEC/CPS</p>
        <p>Versão 0.1 (11/06/2025)</p>
    </div>
</footer>

</body>
</html>
