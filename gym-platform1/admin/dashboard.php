<?php
require_once '../includes/auth.php';
requireRole('admin');

// Conexión a la base de datos
require_once '../config/database.php';
$database = new Database();
$db = $database->getConnection();

// Obtener estadísticas reales
try {
    // Total de usuarios activos
    $query = "SELECT COUNT(*) as total FROM usuarios WHERE estado = 'activo' AND rol_id = 3";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $total_usuarios = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total de entrenadores activos
    $query = "SELECT COUNT(*) as total FROM entrenadores WHERE estado = 'activo'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $total_entrenadores = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total de clases activas
    $query = "SELECT COUNT(*) as total FROM clases WHERE estado = 'activo'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $total_clases = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Total de ingresos (suma de todos los pagos completados)
    $query = "SELECT COALESCE(SUM(monto), 0) as total FROM pagos WHERE estado = 'completado'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $total_ingresos = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    // Ingresos mensuales (últimos 6 meses)
    $query = "
        SELECT 
            DATE_FORMAT(fecha_pago, '%Y-%m') as mes,
            COALESCE(SUM(monto), 0) as ingresos
        FROM pagos 
        WHERE estado = 'completado' 
            AND fecha_pago >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY DATE_FORMAT(fecha_pago, '%Y-%m')
        ORDER BY mes
    ";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $ingresos_mensuales = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Distribución de usuarios por género
    $query = "
        SELECT 
            COALESCE(genero, 'no especificado') as genero,
            COUNT(*) as cantidad
        FROM usuarios 
        WHERE estado = 'activo'
        GROUP BY genero
    ";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $distribucion_genero = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Actividad reciente (logs)
    $query = "
        SELECT 
            l.accion,
            l.detalles,
            l.created_at,
            u.nombre,
            u.apellidos,
            u.email
        FROM logs l
        LEFT JOIN usuarios u ON l.usuario_id = u.id
        ORDER BY l.created_at DESC
        LIMIT 10
    ";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $actividad_reciente = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    // En caso de error, usar valores por defecto
    $total_usuarios = 0;
    $total_entrenadores = 0;
    $total_clases = 0;
    $total_ingresos = 0;
    $ingresos_mensuales = [];
    $distribucion_genero = [];
    $actividad_reciente = [];
}

// Preparar datos para gráficos
$meses_ingresos = [];
$valores_ingresos = [];

foreach($ingresos_mensuales as $ingreso) {
    $meses_ingresos[] = date('M', strtotime($ingreso['mes'] . '-01'));
    $valores_ingresos[] = floatval($ingreso['ingresos']);
}

// Si no hay datos de ingresos, mostrar datos de ejemplo
if(empty($meses_ingresos)) {
    $meses_ingresos = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun'];
    $valores_ingresos = [0, 0, 0, 0, 0, 0];
}

// Preparar datos para gráfico de género
$labels_genero = [];
$data_genero = [];
$colores_genero = [];

foreach($distribucion_genero as $index => $genero) {
    $labels_genero[] = ucfirst($genero['genero']);
    $data_genero[] = intval($genero['cantidad']);
    
    // Asignar colores según el género
    switch($genero['genero']) {
        case 'masculino':
            $colores_genero[] = 'rgba(58, 134, 255, 0.8)';
            break;
        case 'femenino':
            $colores_genero[] = 'rgba(255, 0, 110, 0.8)';
            break;
        default:
            $colores_genero[] = 'rgba(131, 56, 236, 0.8)';
    }
}

// Si no hay datos de género, mostrar datos de ejemplo
if(empty($labels_genero)) {
    $labels_genero = ['Masculino', 'Femenino', 'Otro'];
    $data_genero = [0, 0, 0];
    $colores_genero = [
        'rgba(58, 134, 255, 0.8)',
        'rgba(255, 0, 110, 0.8)',
        'rgba(131, 56, 236, 0.8)'
    ];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - PowerGym</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/x-icon" href="../assets/img/favicon.ico">
    <style>
        :root {
            --primary: #3a86ff;
            --primary-dark: #2667cc;
            --secondary: #ff006e;
            --accent: #8338ec;
            --dark: #1a1a2e;
            --light: #f8f9fa;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
            --gray: #6c757d;
            --light-gray: #e9ecef;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7fa;
            margin: 0;
            color: #333;
        }
        
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar mejorado */
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, var(--dark), #16213e);
            color: white;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100vh;
            z-index: 100;
            transition: all 0.3s;
        }
        
        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }
        
        .profile-img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary);
            margin-bottom: 15px;
        }
        
        .profile h3 {
            margin: 5px 0;
            font-size: 1.1rem;
            font-weight: 600;
        }
        
        .profile p {
            margin: 0;
            font-size: 0.85rem;
            color: rgba(255, 255, 255, 0.7);
        }
        
        .sidebar-nav {
            padding: 20px 0;
        }
        
        .sidebar-nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-nav li {
            margin: 5px 0;
        }
        
        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 12px 25px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.2s;
            position: relative;
        }
        
        .sidebar-nav a:hover {
            color: white;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-nav a.active {
            color: white;
            background: rgba(58, 134, 255, 0.2);
            border-left: 4px solid var(--primary);
        }
        
        .sidebar-nav a.active:before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--primary);
        }
        
        .sidebar-nav i {
            width: 24px;
            text-align: center;
            margin-right: 12px;
            font-size: 1rem;
        }
        
        /* Main Content mejorado */
        .main-content {
            flex: 1;
            margin-left: 280px;
            background-color: #f5f7fa;
            min-height: 100vh;
        }
        
        .main-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            background: white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            position: sticky;
            top: 0;
            z-index: 90;
        }
        
        .main-header h1 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .main-header h1 i {
            color: var(--primary);
            margin-right: 10px;
        }
        
        .header-actions {
            display: flex;
            align-items: center;
        }
        
        .btn-notification {
            position: relative;
            color: var(--gray);
            font-size: 1.1rem;
            margin-left: 20px;
            transition: all 0.2s;
        }
        
        .btn-notification:hover {
            color: var(--primary);
        }
        
        .badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--secondary);
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.6rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Contenido principal */
        .content {
            padding: 30px;
        }
        
        /* Tarjetas de estadísticas mejoradas */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            display: flex;
            align-items: center;
            border-left: 4px solid var(--primary);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            margin-right: 15px;
        }
        
        .stat-info h3 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark);
        }
        
        .stat-info p {
            margin: 5px 0 0;
            font-size: 0.85rem;
            color: var(--gray);
        }
        
        /* Sección de gráficos */
        .row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
        }
        
        .card-header {
            padding: 15px 20px;
            border-bottom: 1px solid var(--light-gray);
            display: flex;
            align-items: center;
        }
        
        .card-header h2 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .card-header i {
            color: var(--primary);
            margin-right: 10px;
            font-size: 1rem;
        }
        
        .card-body {
            padding: 20px;
        }
        
        .chart-container {
            position: relative;
            height: 250px;
            width: 100%;
        }
        
        /* Tabla de actividad reciente */
        .table-responsive {
            overflow-x: auto;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th {
            background-color: var(--light);
            padding: 12px 15px;
            text-align: left;
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--gray);
            border-bottom: 1px solid var(--light-gray);
        }
        
        .table td {
            padding: 12px 15px;
            border-bottom: 1px solid var(--light-gray);
            font-size: 0.9rem;
        }
        
        .table tr:last-child td {
            border-bottom: none;
        }
        
        .table tr:hover {
            background-color: rgba(58, 134, 255, 0.05);
        }
        
        .badge-action {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
                overflow: hidden;
            }
            
            .sidebar-header, .profile h3, .profile p, .sidebar-nav span {
                display: none;
            }
            
            .profile-img {
                width: 40px;
                height: 40px;
                margin-bottom: 0;
            }
            
            .sidebar-nav a {
                justify-content: center;
                padding: 15px 0;
            }
            
            .sidebar-nav i {
                margin-right: 0;
                font-size: 1.2rem;
            }
            
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .row {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .main-header {
                flex-direction: column;
                align-items: flex-start;
                padding: 15px;
            }
            
            .header-actions {
                margin-top: 10px;
                width: 100%;
                justify-content: flex-end;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar mejorado -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="profile">
                    <h3><?php echo htmlspecialchars($_SESSION['user_name'] . ' ' . $_SESSION['user_lastname']); ?></h3>
                    <p>Administrador</p>
                </div>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li class="active">
                        <a href="dashboard.php">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="usuarios/listar.php">
                            <i class="fas fa-users"></i>
                            <span>Usuarios</span>
                        </a>
                    </li>
                    <li>
                        <a href="entrenadores/listar.php">
                            <i class="fas fa-user-shield"></i>
                            <span>Entrenadores</span>
                        </a>
                    </li>
                    <li>
                        <a href="clases/listar.php">
                            <i class="fas fa-dumbbell"></i>
                            <span>Clases</span>
                        </a>
                    </li>
                    <li>
                        <a href="pagos/listar.php">
                            <i class="fas fa-credit-card"></i>
                            <span>Pagos</span>
                        </a>
                    </li>
                    <li>
                        <a href="reportes/index.php">
                            <i class="fas fa-chart-bar"></i>
                            <span>Reportes</span>
                        </a>
                    </li>
                    <li>
                        <a href="../auth/logout.php">
                            <i class="fas fa-sign-out-alt"></i>
                            <span>Cerrar Sesión</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        
        <!-- Main Content mejorado -->
        <div class="main-content">
            <header class="main-header">
                <h1><i class="fas fa-tachometer-alt"></i> Dashboard</h1>
                <div class="header-actions">
                    <div class="user-info">
                        <span class="welcome">Bienvenido, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
                    </div>
                </div>
            </header>
            
            <div class="content">
                <!-- Estadísticas rápidas mejoradas -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon" style="background-color: rgba(58, 134, 255, 0.1); color: var(--primary);">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo $total_usuarios; ?></h3>
                            <p>Usuarios Activos</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background-color: rgba(255, 0, 110, 0.1); color: var(--secondary);">
                            <i class="fas fa-user-shield"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo $total_entrenadores; ?></h3>
                            <p>Entrenadores</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background-color: rgba(131, 56, 236, 0.1); color: var(--accent);">
                            <i class="fas fa-dumbbell"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo $total_clases; ?></h3>
                            <p>Clases Activas</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon" style="background-color: rgba(40, 167, 69, 0.1); color: var(--success);">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="stat-info">
                            <h3>$<?php echo number_format($total_ingresos, 2); ?></h3>
                            <p>Ingresos Totales</p>
                        </div>
                    </div>
                </div>
                
                <!-- Gráficos mejorados -->
                <div class="row">
                    <div class="card">
                        <div class="card-header">
                            <h2><i class="fas fa-chart-line"></i> Ingresos Mensuales</h2>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="incomeChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h2><i class="fas fa-chart-pie"></i> Distribución por Género</h2>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="genderChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Últimos registros mejorados -->
                <div class="card">
                    <div class="card-header">
                        <h2><i class="fas fa-history"></i> Actividad Reciente</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Usuario</th>
                                        <th>Acción</th>
                                        <th>Detalles</th>
                                        <th>Fecha/Hora</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($actividad_reciente)): ?>
                                        <tr>
                                            <td colspan="4" style="text-align: center;">No hay actividad reciente</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach($actividad_reciente as $actividad): ?>
                                            <tr>
                                                <td>
                                                    <?php 
                                                    if($actividad['nombre']) {
                                                        echo htmlspecialchars($actividad['nombre'] . ' ' . $actividad['apellidos']);
                                                    } else {
                                                        echo htmlspecialchars($actividad['email'] ?? 'Sistema');
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $color_class = 'primary';
                                                    $badge_text = $actividad['accion'];
                                                    
                                                    switch($actividad['accion']) {
                                                        case 'login':
                                                            $color_class = 'success';
                                                            $badge_text = 'Inició sesión';
                                                            break;
                                                        case 'registro':
                                                            $color_class = 'primary';
                                                            $badge_text = 'Registro nuevo';
                                                            break;
                                                        case 'creacion':
                                                            $color_class = 'warning';
                                                            $badge_text = 'Creó usuario';
                                                            break;
                                                        default:
                                                            $color_class = 'primary';
                                                    }
                                                    ?>
                                                    <span class="badge-action" style="background-color: rgba(var(--<?php echo $color_class; ?>), 0.1); color: var(--<?php echo $color_class; ?>);">
                                                        <?php echo $badge_text; ?>
                                                    </span>
                                                </td>
                                                <td><?php echo htmlspecialchars($actividad['detalles'] ?? 'N/A'); ?></td>
                                                <td><?php echo date('Y-m-d H:i', strtotime($actividad['created_at'])); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../assets/js/chart.min.js"></script>
    <script src="../assets/js/main.js"></script>
    <script>
    // Gráfico de ingresos mejorado
    const incomeCtx = document.getElementById('incomeChart').getContext('2d');
    const incomeChart = new Chart(incomeCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($meses_ingresos); ?>,
            datasets: [{
                label: 'Ingresos ($)',
                data: <?php echo json_encode($valores_ingresos); ?>,
                backgroundColor: 'rgba(58, 134, 255, 0.05)',
                borderColor: 'rgba(58, 134, 255, 1)',
                borderWidth: 2,
                tension: 0.4,
                fill: true,
                pointBackgroundColor: 'white',
                pointBorderColor: 'rgba(58, 134, 255, 1)',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        padding: 20
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(26, 32, 44, 0.9)',
                    titleFont: { size: 14, weight: 'bold' },
                    bodyFont: { size: 12 },
                    padding: 12,
                    cornerRadius: 8,
                    displayColors: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        callback: function(value) {
                            return '$' + value.toLocaleString();
                        }
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    // Gráfico de distribución por género
    const genderCtx = document.getElementById('genderChart').getContext('2d');
    const genderChart = new Chart(genderCtx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($labels_genero); ?>,
            datasets: [{
                data: <?php echo json_encode($data_genero); ?>,
                backgroundColor: <?php echo json_encode($colores_genero); ?>,
                borderColor: [
                    'rgba(58, 134, 255, 1)',
                    'rgba(255, 0, 110, 1)',
                    'rgba(131, 56, 236, 1)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        usePointStyle: true,
                        padding: 20,
                        font: {
                            size: 12
                        }
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(26, 32, 44, 0.9)',
                    titleFont: { size: 14, weight: 'bold' },
                    bodyFont: { size: 12 },
                    padding: 12,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            let label = context.label || '';
                            let value = context.raw || 0;
                            let total = context.dataset.data.reduce((a, b) => a + b, 0);
                            let percentage = total > 0 ? Math.round((value / total) * 100) : 0;
                            return `${label}: ${value} (${percentage}%)`;
                        }
                    }
                }
            },
            cutout: '70%',
            borderRadius: 5
        }
    });
    </script>
</body>
</html>